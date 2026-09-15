<?php

declare(strict_types=1);

namespace Tests\Feature\Sof;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Operation\Enums\AttentionReason;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Services\OperationAttention;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Sof\Enums\PortCallState;
use App\Domain\Sof\Enums\PortSide;
use App\Domain\Sof\Enums\SofMilestone;
use App\Domain\Sof\Services\PortCallProgress;
use App\Domain\Sof\Services\PortCallSnapshot;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Operation;
use App\Models\OperationStatusChange;
use App\Models\Port;
use App\Models\SofEvent;
use App\Models\SofEventType;
use App\Models\Vessel;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Database\Seeders\ReferenceSofEventTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PortCallProgressTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private Operation $operation;

    private CarbonImmutable $t0;

    protected function setUp(): void
    {
        parent::setUp();

        $this->t0 = CarbonImmutable::parse('2026-09-10 06:00:00', 'UTC');
        CarbonImmutable::setTestNow($this->t0->addDays(5));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class, ReferenceSofEventTypesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->operation = $this->operationFor($this->atlas, OperationStatus::Nominated);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function operationFor(Company $company, OperationStatus $status): Operation
    {
        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        return $this->tenant()->runForCompany($company, function () use ($coal, $taranto, $iskenderun, $status): Operation {
            $vessel = new Vessel(['name' => 'MV Test', 'vessel_type' => 'bulk_carrier']);
            $vessel->save();
            $operation = new Operation([
                'commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id,
                'vessel_id' => $vessel->id, 'eta_discharge' => $this->t0, 'bl_quantity_base' => '18500000.000',
            ]);
            $operation->forceFill(['reference' => 'OP-'.uniqid(), 'status' => $status, 'status_changed_at' => now()])->save();

            return $operation;
        });
    }

    /**
     * Stores an event directly (bypassing the "no future" rule is not needed: all times are in the past).
     */
    private function event(string $code, CarbonImmutable $start, ?CarbonImmutable $end = null, DataConfidence $confidence = DataConfidence::Confirmed, PortSide $side = PortSide::Discharge, ?Operation $operation = null): void
    {
        $operation ??= $this->operation;
        $this->tenant()->runForCompany($this->atlas, function () use ($code, $start, $end, $confidence, $side, $operation): void {
            $type = SofEventType::query()->whereNull('company_id')->where('code', $code)->sole();
            $event = new SofEvent;
            $event->forceFill([
                'operation_id' => $operation->id, 'sof_event_type_id' => $type->id, 'port_side' => $side,
                'occurred_at' => $start, 'ended_at' => $end, 'confidence' => $confidence,
            ])->save();
        });
    }

    private function snapshot(PortSide $side = PortSide::Discharge, ?CarbonImmutable $now = null): PortCallSnapshot
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => app(PortCallProgress::class)->snapshot(
            SofEvent::query()->with('type')->where('operation_id', $this->operation->id)->get(), $side, $now,
        ));
    }

    #[Test]
    public function durations_are_derived_deterministically_and_overlapping_stoppages_count_once(): void
    {
        $t = $this->t0;
        $this->event('arrived_roads', $t);
        $this->event('nor_tendered', $t->addMinutes(20));
        $this->event('all_fast', $t->addHours(20));
        $this->event('commenced_cargo', $t->addHours(24));
        // 6h rain and a 3h truck wait overlapping by 1h → 8h of stoppage, not 9h.
        $this->event('weather_stoppage', $t->addHours(30), $t->addHours(36));
        $this->event('awaiting_trucks', $t->addHours(35), $t->addHours(38), DataConfidence::Imported);
        // A stoppage before cargo work started is outside the cargo window.
        $this->event('equipment_breakdown', $t->addHours(21), $t->addHours(23));
        $this->event('completed_cargo', $t->addHours(84));

        $call = $this->snapshot();

        $this->assertSame(PortCallState::Completed, $call->state);
        $this->assertSame(20 * 60, $call->waitingBeforeBerthMinutes);
        $this->assertSame(60 * 60, $call->grossCargoMinutes);
        $this->assertSame(8 * 60, $call->stoppageMinutes);
        $this->assertSame(52 * 60, $call->netWorkingMinutes);
        // Milestones only carry "confirmed", so the call's confidence is confirmed.
        $this->assertSame(DataConfidence::Confirmed, $call->confidence);
        $this->assertSame($t->addHours(24)->toIso8601String(), $call->at(SofMilestone::CommencedCargo)?->toIso8601String());
    }

    #[Test]
    public function an_open_stoppage_during_cargo_work_means_stopped_and_counts_until_now(): void
    {
        $t = $this->t0;
        $this->event('all_fast', $t, confidence: DataConfidence::Estimated);
        $this->event('commenced_cargo', $t->addHours(2));
        $this->event('weather_stoppage', $t->addHours(10));

        $now = $t->addHours(12)->addMinutes(30);
        $call = $this->snapshot(now: $now);

        $this->assertSame(PortCallState::Stopped, $call->state);
        $this->assertSame(630, $call->grossCargoMinutes);
        $this->assertSame(150, $call->stoppageMinutes);
        $this->assertSame(480, $call->netWorkingMinutes);
        $this->assertCount(1, $call->openStoppages);
        $this->assertSame(DataConfidence::Estimated, $call->confidence);
    }

    #[Test]
    public function states_follow_the_highest_milestone_reached_per_side(): void
    {
        $this->assertSame(PortCallState::NotArrived, $this->snapshot()->state);
        $this->assertSame(DataConfidence::Missing, $this->snapshot()->confidence);

        $this->event('nor_tendered', $this->t0);
        $this->assertSame(PortCallState::Awaiting, $this->snapshot()->state);
        $this->event('all_fast', $this->t0->addHours(3));
        $this->assertSame(PortCallState::Berthed, $this->snapshot()->state);
        $this->event('commenced_cargo', $this->t0->addHours(4));
        $this->assertSame(PortCallState::Working, $this->snapshot()->state);
        $this->event('sailed', $this->t0->addDays(3));
        $this->assertSame(PortCallState::Departed, $this->snapshot()->state);

        $this->assertSame(PortCallState::NotArrived, $this->snapshot(PortSide::Load)->state);
        // Events after "now" are ignored (a snapshot as of an earlier moment).
        $this->assertSame(PortCallState::Awaiting, $this->snapshot(now: $this->t0->addHour())->state);
    }

    #[Test]
    public function an_operation_behind_its_sof_is_flagged_in_php_and_sql_and_can_be_moved_with_the_sof_as_reason(): void
    {
        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->event('arrived_roads', $this->t0);
        $this->event('all_fast', $this->t0->addHours(20));

        $attention = app(OperationAttention::class);
        $this->tenant()->runForCompany($this->atlas, function () use ($attention): void {
            $fresh = Operation::query()->findOrFail($this->operation->id);
            $this->assertContains(AttentionReason::StatusBehindSof, $attention->reasons($fresh));
            $this->assertTrue($attention->scope(Operation::query()->whereKey($this->operation->id))->exists());
        });

        // Suggestion proposes the next single step (Nominated → Arrived), citing the SOF.
        $page = $this->actingAs($operations)->get("/operations/{$this->operation->ulid}")->assertOk()
            ->assertSee(__('operations.move_to', ['status' => OperationStatus::Arrived->label()]))
            ->assertSee(__('sof.states.berthed'));
        $this->assertStringContainsString(__('sof.types.all_fast'), (string) $page->getContent());

        $this->actingAs($operations)->post("/operations/{$this->operation->ulid}/transition", [
            'to' => 'arrived', 'reason' => 'Per statement of facts: All fast / berthed at 11.09.2026 05:00 (Europe/Istanbul)',
        ])->assertSessionHasNoErrors();
        $this->actingAs($operations)->post("/operations/{$this->operation->ulid}/transition", ['to' => 'berthed'])->assertSessionHasNoErrors();

        $this->tenant()->runForCompany($this->atlas, function () use ($attention): void {
            $fresh = Operation::query()->findOrFail($this->operation->id);
            $this->assertSame(OperationStatus::Berthed, $fresh->status);
            // The SOF rule is resolved; only the (unrelated) missing supplier/buyer rule remains, in PHP and SQL alike.
            $this->assertSame([AttentionReason::CounterpartiesMissing], $attention->reasons($fresh));
            $this->assertTrue($attention->scope(Operation::query()->whereKey($this->operation->id))->exists());
            $this->assertStringStartsWith('Per statement of facts', (string) OperationStatusChange::query()->where('to_status', 'arrived')->value('reason'));
        });
    }

    #[Test]
    public function completion_requires_the_discharge_sof_to_show_it_when_an_sof_is_kept(): void
    {
        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $discharging = $this->operationFor($this->atlas, OperationStatus::Discharging);
        $this->event('commenced_cargo', $this->t0, operation: $discharging);

        $this->actingAs($operations)->post("/operations/{$discharging->ulid}/transition", ['to' => 'completed'])
            ->assertSessionHasErrors(['transition' => __('operations.blockers.sof_not_completed')]);

        $this->event('completed_cargo', $this->t0->addDays(2), operation: $discharging);
        $this->actingAs($operations)->post("/operations/{$discharging->ulid}/transition", ['to' => 'completed'])->assertSessionHasNoErrors();

        // Without any discharge SOF the manual path stays open (not every company keeps an SOF here).
        $manual = $this->operationFor($this->atlas, OperationStatus::Discharging);
        $this->actingAs($operations)->post("/operations/{$manual->ulid}/transition", ['to' => 'completed'])->assertSessionHasNoErrors();
    }

    #[Test]
    public function php_and_sql_attention_agree_across_statuses_removed_events_and_sides(): void
    {
        $cases = [
            [OperationStatus::Arrived, 'commenced_cargo', PortSide::Discharge, false, true],
            [OperationStatus::Discharging, 'commenced_cargo', PortSide::Discharge, false, false],
            [OperationStatus::Discharging, 'completed_cargo', PortSide::Discharge, false, true],
            [OperationStatus::Planned, 'all_fast', PortSide::Load, false, false],
            [OperationStatus::Berthed, 'completed_cargo', PortSide::Discharge, true, false],
            [OperationStatus::Draft, 'all_fast', PortSide::Discharge, false, false],
        ];

        $attention = app(OperationAttention::class);

        foreach ($cases as $index => [$status, $code, $side, $removed, $expected]) {
            $operation = $this->operationFor($this->atlas, $status);
            $this->event($code, $this->t0, side: $side, operation: $operation);
            if ($removed) {
                $this->tenant()->runForCompany($this->atlas, fn () => SofEvent::query()->where('operation_id', $operation->id)->delete());
            }

            $this->tenant()->runForCompany($this->atlas, function () use ($attention, $operation, $expected, $index): void {
                $fresh = Operation::query()->findOrFail($operation->id);
                $php = in_array(AttentionReason::StatusBehindSof, $attention->reasons($fresh), true);
                // Isolate the SOF rule: the other rules are covered elsewhere, but this row must at least match PHP overall.
                $sql = $attention->scope(Operation::query()->whereKey($operation->id))->exists();
                $this->assertSame($expected, $php, "case {$index} (php)");
                $this->assertSame($attention->reasons($fresh) !== [], $sql, "case {$index} (sql)");
            });
        }
    }
}
