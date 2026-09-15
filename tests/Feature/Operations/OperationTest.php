<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Operation\Enums\AttentionReason;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Services\CompanySequenceGenerator;
use App\Domain\Operation\Services\OperationAttention;
use App\Domain\Operation\Services\OperationStateMachine;
use App\Domain\Vessel\Enums\VesselType;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use App\Models\Vessel;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class OperationTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $operations;

    private Commodity $coal;

    private Port $taranto;

    private Port $iskenderun;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);

        [$this->coal, $this->taranto, $this->iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);
    }

    private function vessel(Company $company, string $name = 'MV Aurora'): Vessel
    {
        return $this->tenant()->runForCompany($company, function () use ($name): Vessel {
            $vessel = new Vessel(['name' => $name, 'vessel_type' => VesselType::BulkCarrier]);
            $vessel->save();

            return $vessel;
        });
    }

    private function counterparty(Company $company, string $name, CounterpartyType $type): Counterparty
    {
        return $this->tenant()->runForCompany($company, function () use ($name, $type): Counterparty {
            $counterparty = Counterparty::factory()->create(['name' => $name]);
            $assignment = new CounterpartyTypeAssignment;
            $assignment->forceFill(['counterparty_id' => $counterparty->id, 'type' => $type])->save();

            return $counterparty;
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Aurora coal Q4',
            'commodity' => $this->coal->ulid,
            'load_port' => $this->taranto->ulid,
            'discharge_port' => $this->iskenderun->ulid,
            'bl_quantity' => '18500',
            'bl_quantity_unit' => 't',
            'bl_date' => '2026-09-10',
            'laycan_start' => '2026-09-01',
            'laycan_end' => '2026-09-05',
            'eta_discharge' => '2026-10-01T09:00',
        ], $overrides);
    }

    private function create(array $overrides = [], ?User $actor = null): Operation
    {
        $this->actingAs($actor ?? $this->operations)->post('/operations', $this->payload($overrides))->assertSessionHasNoErrors();

        return $this->tenant()->runForCompany($this->atlas, fn () => Operation::query()->latest('id')->firstOrFail());
    }

    private function transition(Operation $operation, OperationStatus $to, ?string $reason = null): TestResponse
    {
        return $this->actingAs($this->operations)->post("/operations/{$operation->ulid}/transition", ['to' => $to->value, 'reason' => $reason]);
    }

    #[Test]
    public function an_operation_is_created_as_draft_with_a_reference_utc_eta_and_normalized_bl_quantity(): void
    {
        $operation = $this->create();

        $this->assertMatchesRegularExpression('/^OP-\d{4}-0001$/', $operation->reference);
        $this->assertSame(OperationStatus::Draft, $operation->status);
        // 09:00 in Iskenderun (UTC+3) is 06:00 UTC.
        $this->assertSame('2026-10-01 06:00:00', $operation->eta_discharge?->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('18500000.000', $operation->bl_quantity_base);
        $this->assertSame('18500.000000', $operation->bl_quantity_original);
        $this->assertSame('t', $operation->bl_quantity_unit);
        $this->assertCount(1, $this->tenant()->runForCompany($this->atlas, fn () => $operation->statusChanges()->get()));

        $this->actingAs($this->operations)->get("/operations/{$operation->ulid}")
            ->assertOk()
            ->assertSee('1 Oct 2026 09:00 (GMT+03:00)')
            ->assertSee('18,500.000 t');
    }

    #[Test]
    public function references_are_sequential_per_company_and_a_rollback_releases_the_number(): void
    {
        $first = $this->create();
        $second = $this->create();
        $this->assertSame(substr($first->reference, 0, -4).'0002', $second->reference);

        $rival = Company::factory()->create();
        $rivalOps = $this->memberWithRole($rival, SystemRole::OperationsManager);
        $this->actingAs($rivalOps)->post('/operations', $this->payload())->assertSessionHasNoErrors();
        $this->assertStringEndsWith('-0001', $this->tenant()->runForCompany($rival, fn () => Operation::query()->sole()->reference));

        $generator = app(CompanySequenceGenerator::class);
        $this->tenant()->runForCompany($this->atlas, function () use ($generator): void {
            try {
                DB::transaction(function () use ($generator): void {
                    $this->assertSame(1, $generator->next('probe'));
                    throw new \RuntimeException('rollback');
                });
            } catch (\RuntimeException) {
            }

            $this->assertSame(1, DB::transaction(fn () => $generator->next('probe')));
        });
    }

    #[Test]
    public function the_eta_is_interpreted_in_the_discharge_port_time_zone_across_daylight_saving(): void
    {
        // Rome switches to UTC+1 on 25 Oct 2026; 09:00 local on 26 Oct is 08:00 UTC, on 24 Oct 07:00 UTC.
        $winter = $this->create(['load_port' => $this->iskenderun->ulid, 'discharge_port' => $this->taranto->ulid, 'eta_discharge' => '2026-10-26T09:00']);
        $summer = $this->create(['load_port' => $this->iskenderun->ulid, 'discharge_port' => $this->taranto->ulid, 'eta_discharge' => '2026-10-24T09:00']);

        $this->assertSame('08:00', $winter->eta_discharge?->utc()->format('H:i'));
        $this->assertSame('07:00', $summer->eta_discharge?->utc()->format('H:i'));

        $this->actingAs($this->operations)->get("/operations/{$winter->ulid}/edit")->assertSee('value="2026-10-26T09:00"', false);
    }

    #[Test]
    public function records_of_other_companies_cannot_be_referenced(): void
    {
        $rival = Company::factory()->create();
        $foreignVessel = $this->vessel($rival, 'Rival Vessel');
        $foreignSupplier = $this->counterparty($rival, 'Rival Supplier', CounterpartyType::Supplier);
        $foreignPort = $this->tenant()->runForCompany($rival, function (): Port {
            $port = new Port(['name' => 'Rival Jetty', 'country_code' => 'TR', 'timezone' => 'Europe/Istanbul']);
            $port->save();

            return $port;
        });

        $this->actingAs($this->operations)->post('/operations', $this->payload([
            'vessel' => $foreignVessel->ulid,
            'supplier' => $foreignSupplier->ulid,
            'discharge_port' => $foreignPort->ulid,
        ]))->assertSessionHasErrors(['vessel', 'supplier', 'discharge_port']);

        $this->assertSame(0, $this->tenant()->runForCompany($this->atlas, fn () => Operation::query()->count()));
    }

    #[Test]
    public function business_rules_are_enforced(): void
    {
        $buyerOnly = $this->counterparty($this->atlas, 'Iskenderun Steel', CounterpartyType::Buyer);

        $this->actingAs($this->operations)->post('/operations', $this->payload(['supplier' => $buyerOnly->ulid]))
            ->assertSessionHasErrors(['supplier' => __('operations.errors.counterparty_type', ['type' => CounterpartyType::Supplier->label()])]);
        $this->actingAs($this->operations)->post('/operations', $this->payload(['discharge_port' => $this->taranto->ulid]))
            ->assertSessionHasErrors('discharge_port');
        $this->actingAs($this->operations)->post('/operations', $this->payload(['bl_quantity_unit' => 'm3']))
            ->assertSessionHasErrors('bl_quantity_unit');
        $this->actingAs($this->operations)->post('/operations', $this->payload(['laycan_end' => '2026-08-01']))
            ->assertSessionHasErrors('laycan_end');
    }

    #[Test]
    public function the_lifecycle_follows_explicit_transitions_with_guards(): void
    {
        $operation = $this->create(['bl_quantity' => '', 'eta_discharge' => '']);

        $this->transition($operation, OperationStatus::Discharging)->assertSessionHasErrors(['transition' => __('operations.blockers.not_allowed')]);
        $this->transition($operation, OperationStatus::Planned)->assertSessionHasNoErrors();
        $this->transition($operation, OperationStatus::Nominated)->assertSessionHasErrors(['transition' => __('operations.blockers.vessel_required')]);

        $vessel = $this->vessel($this->atlas);
        $this->actingAs($this->operations)->put("/operations/{$operation->ulid}", $this->payload(['vessel' => $vessel->ulid, 'bl_quantity' => '']))->assertSessionHasNoErrors();

        foreach ([OperationStatus::Nominated, OperationStatus::Arrived, OperationStatus::Berthed] as $status) {
            $this->transition($operation, $status)->assertSessionHasNoErrors();
        }
        $this->transition($operation, OperationStatus::Discharging)->assertSessionHasErrors(['transition' => __('operations.blockers.bl_quantity_required')]);

        $this->actingAs($this->operations)->put("/operations/{$operation->ulid}", $this->payload(['vessel' => $vessel->ulid]))->assertSessionHasNoErrors();
        $this->transition($operation, OperationStatus::Discharging)->assertSessionHasNoErrors();
        $this->transition($operation, OperationStatus::Completed)->assertSessionHasNoErrors();
        $this->transition($operation, OperationStatus::Reconciled)->assertSessionHasErrors(['transition' => __('operations.blockers.reconciliation_required')]);

        $operation->refresh();
        $this->assertSame(OperationStatus::Completed, $operation->status);
        // Draft on creation + planned, nominated, arrived, berthed, discharging, completed.
        $this->assertCount(7, $this->tenant()->runForCompany($this->atlas, fn () => $operation->statusChanges()->get()));
        $this->assertCount(6, $this->auditEntries(AuditEvent::OperationStatusChanged));

        $this->actingAs($this->operations)->get("/operations/{$operation->ulid}")
            ->assertSee(__('operations.blockers.reconciliation_required'));
    }

    #[Test]
    public function key_commercial_data_is_locked_after_completion(): void
    {
        $operation = $this->create(['vessel' => $this->vessel($this->atlas)->ulid]);
        foreach ([OperationStatus::Planned, OperationStatus::Nominated, OperationStatus::Arrived, OperationStatus::Berthed, OperationStatus::Discharging, OperationStatus::Completed] as $status) {
            $this->transition($operation, $status)->assertSessionHasNoErrors();
        }

        $vesselUlid = $this->tenant()->runForCompany($this->atlas, fn () => Vessel::query()->value('ulid'));
        $this->actingAs($this->operations)->put("/operations/{$operation->ulid}", $this->payload(['vessel' => $vesselUlid, 'bl_quantity' => '18400']))
            ->assertSessionHasErrors(['bl_quantity_base' => __('operations.errors.key_data_locked')]);
        $this->actingAs($this->operations)->put("/operations/{$operation->ulid}", $this->payload(['vessel' => $vesselUlid, 'notes' => 'Final outturn pending survey report']))
            ->assertSessionHasNoErrors();

        $this->assertSame('18500000.000', $operation->fresh()?->bl_quantity_base);
    }

    #[Test]
    public function cancellation_requires_a_reason_and_is_terminal(): void
    {
        $operation = $this->create();

        $this->transition($operation, OperationStatus::Cancelled)->assertSessionHasErrors(['transition' => __('operations.errors.reason_required')]);
        $this->transition($operation, OperationStatus::Cancelled, 'Buyer withdrew nomination')->assertSessionHasNoErrors();

        $operation->refresh();
        $this->assertSame(OperationStatus::Cancelled, $operation->status);
        $this->assertSame('Buyer withdrew nomination', $operation->cancellation_reason);
        $this->assertSame([], app(OperationStateMachine::class)->nextStatuses(OperationStatus::Cancelled));
        $this->actingAs($this->operations)->get("/operations/{$operation->ulid}/edit")->assertForbidden();
        $this->transition($operation, OperationStatus::Planned)->assertSessionHasErrors('transition');

        $this->assertSame('Buyer withdrew nomination', $this->auditEntries(AuditEvent::OperationStatusChanged)->sole()->reason);
    }

    #[Test]
    public function permissions_separate_viewing_editing_and_moving_operations(): void
    {
        $operation = $this->create();
        $port = $this->memberWithRole($this->atlas, SystemRole::PortOperator);
        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);

        $this->actingAs($executive)->get("/operations/{$operation->ulid}")->assertOk()->assertDontSee(__('operations.next_steps'));
        $this->actingAs($executive)->get('/operations/create')->assertForbidden();
        $this->actingAs($port)->get("/operations/{$operation->ulid}/edit")->assertOk();
        $this->actingAs($port)->post("/operations/{$operation->ulid}/transition", ['to' => 'planned'])->assertForbidden();
        $this->actingAs($finance)->put("/operations/{$operation->ulid}", $this->payload())->assertForbidden();
    }

    #[Test]
    public function another_companys_operation_does_not_exist_for_us(): void
    {
        $rival = Company::factory()->create();
        $rivalOps = $this->memberWithRole($rival, SystemRole::OperationsManager);
        $this->actingAs($rivalOps)->post('/operations', $this->payload(['title' => 'Rival secret shipment']))->assertSessionHasNoErrors();
        $foreign = $this->tenant()->runForCompany($rival, fn () => Operation::query()->sole());

        $this->actingAs($this->operations)->get('/operations')->assertDontSee('Rival secret shipment');
        $this->actingAs($this->operations)->get('/operations?q=Rival')->assertDontSee('Rival secret shipment');
        $this->actingAs($this->operations)->get("/operations/{$foreign->ulid}")->assertNotFound();
        $this->actingAs($this->operations)->get("/operations/{$foreign->ulid}/edit")->assertNotFound();
        $this->actingAs($this->operations)->put("/operations/{$foreign->ulid}", $this->payload())->assertNotFound();
        $this->actingAs($this->operations)->post("/operations/{$foreign->ulid}/transition", ['to' => 'cancelled', 'reason' => 'x'])->assertNotFound();

        $this->assertSame(OperationStatus::Draft, $this->tenant()->runForCompany($rival, fn () => $foreign->fresh()?->status));
    }

    #[Test]
    public function attention_rules_agree_in_php_and_sql_and_drive_the_dashboard(): void
    {
        $now = CarbonImmutable::parse('2026-09-20 12:00:00', 'UTC');
        CarbonImmutable::setTestNow($now);
        $vessel = $this->vessel($this->atlas);
        $supplier = $this->counterparty($this->atlas, 'Mediterranean Coal', CounterpartyType::Supplier);
        $buyer = $this->counterparty($this->atlas, 'Iskenderun Steel', CounterpartyType::Buyer);

        $make = function (OperationStatus $status, array $attributes): Operation {
            return $this->tenant()->runForCompany($this->atlas, function () use ($status, $attributes): Operation {
                $operation = new Operation([
                    'commodity_id' => $this->coal->id, 'load_port_id' => $this->taranto->id, 'discharge_port_id' => $this->iskenderun->id,
                    ...$attributes,
                ]);
                $operation->forceFill(['reference' => 'T-'.uniqid(), 'status' => $status, 'status_changed_at' => now()])->save();

                return $operation;
            });
        };

        $healthy = $make(OperationStatus::Nominated, ['vessel_id' => $vessel->id, 'eta_discharge' => $now->addDay(), 'supplier_id' => $supplier->id, 'buyer_id' => $buyer->id, 'bl_quantity_base' => '1000.000']);
        $overdue = $make(OperationStatus::Nominated, ['vessel_id' => $vessel->id, 'eta_discharge' => $now->subHour(), 'supplier_id' => $supplier->id, 'buyer_id' => $buyer->id]);
        $noEta = $make(OperationStatus::Planned, []);
        $noBl = $make(OperationStatus::Discharging, ['vessel_id' => $vessel->id, 'supplier_id' => $supplier->id, 'buyer_id' => $buyer->id]);
        $noParties = $make(OperationStatus::Arrived, ['vessel_id' => $vessel->id, 'bl_quantity_base' => '1000.000']);
        $draft = $make(OperationStatus::Draft, []);
        $cancelled = $make(OperationStatus::Cancelled, []);

        $attention = app(OperationAttention::class);
        $this->tenant()->set($this->atlas);
        $this->assertSame([], $attention->reasons($healthy, $now));
        $this->assertSame([AttentionReason::EtaOverdue], $attention->reasons($overdue, $now));
        $this->assertSame([AttentionReason::EtaMissing], $attention->reasons($noEta, $now));
        $this->assertSame([AttentionReason::BlQuantityMissing], $attention->reasons($noBl, $now));
        $this->assertSame([AttentionReason::CounterpartiesMissing], $attention->reasons($noParties, $now));
        $this->assertSame([], $attention->reasons($draft, $now));
        $this->assertSame([], $attention->reasons($cancelled, $now));

        $sqlIds = $this->tenant()->runForCompany($this->atlas, fn () => $attention->scope(Operation::query(), $now)->pluck('id')->sort()->values()->all());
        $phpIds = collect([$healthy, $overdue, $noEta, $noBl, $noParties, $draft, $cancelled])
            ->filter(fn (Operation $o) => $attention->reasons($o, $now) !== [])->pluck('id')->sort()->values()->all();
        $this->assertSame($phpIds, $sqlIds);
        $this->tenant()->clear();

        // Another company's problems never inflate our count.
        $rival = Company::factory()->create();
        $this->tenant()->runForCompany($rival, function () {
            $operation = new Operation(['commodity_id' => $this->coal->id, 'load_port_id' => $this->taranto->id, 'discharge_port_id' => $this->iskenderun->id]);
            $operation->forceFill(['reference' => 'R-1', 'status' => OperationStatus::Planned, 'status_changed_at' => now()])->save();
        });

        $this->actingAs($this->operations)->get('/dashboard')->assertSee(trans_choice('operations.attention_banner', 4, ['count' => 4]));
        $this->actingAs($this->operations)->get('/operations?attention=1')
            ->assertSee($overdue->reference)->assertDontSee($healthy->reference)->assertSee(AttentionReason::EtaOverdue->label());

        CarbonImmutable::setTestNow();
    }

    #[Test]
    public function every_open_status_can_still_reach_an_end(): void
    {
        $machine = app(OperationStateMachine::class);

        foreach (OperationStatus::cases() as $status) {
            $reachable = [$status];
            $queue = [$status];
            while ($queue !== []) {
                foreach ($machine->nextStatuses(array_shift($queue)) as $next) {
                    if (! in_array($next, $reachable, true)) {
                        $reachable[] = $next;
                        $queue[] = $next;
                    }
                }
            }

            $this->assertTrue(
                in_array(OperationStatus::Closed, $reachable, true) || in_array(OperationStatus::Cancelled, $reachable, true),
                "Status [{$status->value}] cannot reach an end state.",
            );
        }
    }
}
