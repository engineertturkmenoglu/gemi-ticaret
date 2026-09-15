<?php

declare(strict_types=1);

namespace Tests\Feature\Laytime;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStage;
use App\Domain\Sof\Actions\RecordSofEvent;
use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Enums\PortSide;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\LaytimeCalculation;
use App\Models\LaytimeOverride;
use App\Models\Operation;
use App\Models\Port;
use App\Models\SofEvent;
use App\Models\SofEventType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Database\Seeders\ReferenceSofEventTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The unit-test scenario on real records: 10,000 t at 5,000 t/day, NOR 05:00 UTC + 6 h notice, rain excepted.
 */
final class LaytimeCalculationTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $commercial;

    private Operation $operation;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class, ReferenceSofEventTypesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->commercial = $this->memberWithRole($this->atlas, SystemRole::CommercialManager);
        $this->operation = $this->operationWithoutTerms();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function operationWithoutTerms(): Operation
    {
        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        return $this->tenant()->runForCompany($this->atlas, function () use ($coal, $taranto, $iskenderun): Operation {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-LT', 'status' => OperationStatus::Completed, 'status_changed_at' => now(),
                'bl_quantity_base' => '10000000.000', 'bl_quantity_original' => '10000', 'bl_quantity_unit' => 't'])->save();

            $record = app(RecordSofEvent::class);
            $type = fn (string $code) => SofEventType::query()->whereNull('company_id')->where('code', $code)->sole();
            foreach ([
                ['nor_tendered', '2026-09-07 05:00', null], ['commenced_cargo', '2026-09-07 12:00', null],
                ['weather_stoppage', '2026-09-07 20:00', '2026-09-07 23:00'], ['awaiting_trucks', '2026-09-08 02:00', '2026-09-08 04:00'],
                ['completed_cargo', '2026-09-09 17:00', null],
            ] as [$code, $at, $end]) {
                $record($this->commercial, $operation, new SofEventData($type($code), PortSide::Discharge, CarbonImmutable::parse($at, 'UTC'), $end ? CarbonImmutable::parse($end, 'UTC') : null, DataConfidence::Confirmed));
            }

            return $operation;
        });
    }

    private function terms(): void
    {
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $owner = Counterparty::factory()->create(['name' => 'Aurora Maritime']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $owner->id, 'type' => CounterpartyType::Shipowner])->save();
            $contract = app(SaveContract::class)(new ContractData(type: ContractType::VoyageCharter, reference: 'CP-LT', status: ContractStatus::Active, counterparty: $owner,
                dischargeRate: '5000', dischargeRateUnit: UnitOfMeasure::MetricTonne, laytimeBasis: LaytimeBasis::Shinc, noticeTimeHours: 6,
                demurrageRatePerDay: '12000', despatchRatePerDay: '6000', demurrageCurrency: 'USD', claimTimeBarDays: 90));
            app(LinkContractToOperation::class)->link($this->commercial, $contract, $this->operation);
        });
    }

    private function url(): string
    {
        return "/operations/{$this->operation->ulid}/laytime";
    }

    /**
     * @param  array<string, string>  $data
     */
    private function override(array $data, ?User $actor = null): TestResponse
    {
        return $this->actingAs($actor ?? $this->commercial)->from($this->url())->post($this->url().'/overrides', $data);
    }

    private function weather(): SofEvent
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => SofEvent::query()->whereHas('type', fn ($q) => $q->where('code', 'weather_stoppage'))->sole());
    }

    #[Test]
    public function laytime_is_calculated_from_terms_and_facts_saved_and_overridden_visibly(): void
    {
        $this->actingAs($this->commercial)->get($this->url())->assertOk()->assertSee(__('laytime.missing.laytime_terms'));

        $this->terms();
        $this->actingAs($this->commercial)->get($this->url())->assertOk()
            ->assertSee('data-stage="final"', false)
            ->assertSee('$1,500.00', false)
            ->assertSee('09.09.2026 17:00', false) // expired 14:00 UTC, shown in Iskenderun time
            ->assertSee('data-period-effect="excluded"', false);

        $this->actingAs($this->commercial)->get("/operations/{$this->operation->ulid}")->assertOk()->assertSee('data-progress-laytime', false)->assertSee('9 Sep 17:00');

        $this->actingAs($this->commercial)->post($this->url())->assertSessionHas('status', __('laytime.flash.saved'));
        $this->actingAs($this->commercial)->post($this->url())->assertSessionHas('status', __('laytime.flash.unchanged'));
        $first = $this->tenant()->runForCompany($this->atlas, fn () => LaytimeCalculation::query()->sole());
        $this->assertSame([ReconciliationStage::Final, 2880, 180, '1500.0000', 'USD'], [$first->stage, $first->used_minutes, $first->demurrage_minutes, $first->demurrage_amount, $first->currency]);
        $this->assertSame('2026-09-07T05:00:00Z', $first->inputs['nor_tendered_at']);

        // The charter party does not except this rain: counts → expires 11:00 UTC, 360 min demurrage.
        $this->override(['field' => 'period_effect', 'sof_event' => $this->weather()->ulid, 'effect' => 'counts', 'reason' => ''])->assertSessionHasErrors('reason');
        $this->override(['field' => 'period_effect', 'sof_event' => $this->weather()->ulid, 'effect' => 'counts', 'reason' => 'CP clause 17: weather during discharge counts'])->assertSessionHasNoErrors();
        $this->actingAs($this->commercial)->get($this->url())->assertOk()->assertSee('$3,000.00', false)->assertSee('data-overrides-active', false)->assertSee('CP clause 17');

        $this->actingAs($this->commercial)->post($this->url())->assertSessionHas('status', __('laytime.flash.saved'));
        $second = $this->tenant()->runForCompany($this->atlas, fn () => LaytimeCalculation::query()->latest('id')->firstOrFail());
        $this->assertSame(['3000.0000', 1], [$second->demurrage_amount, count($second->inputs['overrides'])]);

        $override = $this->tenant()->runForCompany($this->atlas, fn () => LaytimeOverride::query()->sole());
        $this->assertSame([['effect' => 'excluded'], ['effect' => 'counts']], [$override->old_value, $override->new_value]);
        $this->assertCount(1, $this->auditEntries(AuditEvent::LaytimeOverrideAdded));

        $this->actingAs($this->commercial)->from($this->url())->post("/laytime-overrides/{$override->ulid}/revoke", ['reason' => 'Owners accepted the exception'])->assertSessionHasNoErrors();
        $this->actingAs($this->commercial)->get($this->url())->assertOk()->assertSee('$1,500.00', false)->assertSee('data-override-active="0"', false);
        $this->assertCount(1, $this->auditEntries(AuditEvent::LaytimeOverrideRevoked));

        // Completion corrected to 16:00 local (13:00 UTC): 60 minutes saved → despatch 250 USD.
        $this->override(['field' => 'completed_at', 'at' => '2026-09-09T16:00', 'reason' => 'Hoses disconnected per signed SOF'])->assertSessionHasNoErrors();
        $this->actingAs($this->commercial)->get($this->url())->assertOk()->assertSee('$250.00', false)->assertSee(__('laytime.overridden_from', ['value' => '09.09.2026 20:00']));
        $this->override(['field' => 'allowed_hours', 'hours' => '-3', 'reason' => 'Bad input test'])->assertSessionHasErrors(['hours' => __('laytime.errors.allowed_hours')]);
        $this->assertCount(2, $this->auditEntries(AuditEvent::LaytimeCalculated));
        $this->assertCount(2, $this->auditEntries(AuditEvent::LaytimeOverrideAdded));
    }

    #[Test]
    public function laytime_permissions_and_tenant_isolation(): void
    {
        $this->terms();

        $manager = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->actingAs($manager)->get($this->url())->assertOk()->assertSee('data-save-laytime', false);
        $this->override(['field' => 'notice_hours', 'hours' => '12', 'reason' => 'Should not be allowed'], $manager)->assertForbidden();

        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $this->actingAs($executive)->get($this->url())->assertOk()->assertDontSee('data-save-laytime', false);
        $this->actingAs($executive)->post($this->url())->assertForbidden();

        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get($this->url())->assertForbidden();

        $this->override(['field' => 'notice_hours', 'hours' => '12', 'reason' => 'NOR clause gives 12 hours'])->assertSessionHasNoErrors();
        $override = $this->tenant()->runForCompany($this->atlas, fn () => LaytimeOverride::query()->sole());

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get($this->url())->assertNotFound();
        $this->actingAs($intruder)->post($this->url().'/overrides', ['field' => 'notice_hours', 'hours' => '0', 'reason' => 'Intrusion attempt'])->assertNotFound();
        $this->actingAs($intruder)->post("/laytime-overrides/{$override->ulid}/revoke", ['reason' => 'Intrusion attempt'])->assertNotFound();
        $this->assertNull($override->fresh()?->revoked_at);
    }
}
