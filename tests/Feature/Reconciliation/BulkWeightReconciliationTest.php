<?php

declare(strict_types=1);

namespace Tests\Feature\Reconciliation;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Cargo\Actions\SaveToleranceProfile;
use App\Domain\Cargo\DTOs\ToleranceProfileData;
use App\Domain\Cargo\Enums\ToleranceScope;
use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Logistics\Actions\RecordTruckArrival;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckArrivalData;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStage;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reconciliation\Services\ReconciliationEngine;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Operation;
use App\Models\Port;
use App\Models\ReconciliationRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class BulkWeightReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $manager;

    private Operation $operation;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->manager = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->operation = $this->operationFor($this->atlas, 'Steam coal');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function operationFor(Company $company, string $commodity): Operation
    {
        [$cargo, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', $commodity)->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        return $this->tenant()->runForCompany($company, function () use ($cargo, $taranto, $iskenderun): Operation {
            $operation = new Operation(['commodity_id' => $cargo->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-'.uniqid(), 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();

            return $operation;
        });
    }

    private function setUpCommercialTerms(): void
    {
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $operation = $this->operation->loadMissing(['commodity', 'loadPort', 'dischargePort']);
            $save = app(SaveToleranceProfile::class);
            $save(new ToleranceProfileData(ToleranceScope::Operation, '0.10', '0.20', $operation->commodity));
            $save(new ToleranceProfileData(ToleranceScope::Leg, '0.10', '0.30', $operation->commodity, minimumTolerance: Quantity::of('20', UnitOfMeasure::Kilogram)));

            $supplier = Counterparty::factory()->create(['name' => 'Mediterranean Coal Trading']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $supplier->id, 'type' => CounterpartyType::Supplier])->save();
            $contract = app(SaveContract::class)(new ContractData(
                type: ContractType::Purchase, reference: 'PC-2026-017', status: ContractStatus::Active, counterparty: $supplier, commodity: $operation->commodity,
                priceBasis: PriceBasis::Fixed, unitPrice: '118.50', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
            ));
            app(LinkContractToOperation::class)->link($this->manager, $contract, $operation);
        });
    }

    private function trips(): void
    {
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $load = app(RecordTruckLoad::class);
            $arrive = app(RecordTruckArrival::class);
            foreach ([['31 AL 1', '32140', '32050'], ['31 AL 2', '31000', '30000'], ['31 AL 3', '30500', null]] as $i => [$plate, $port, $destination]) {
                $leg = $load($this->manager, $this->operation, new TruckLoadData($plate, WeighbridgeReading::from(null, null, $port, UnitOfMeasure::Kilogram), CarbonImmutable::parse('2026-09-15 06:00', 'UTC')->addMinutes($i * 10)));
                if ($destination !== null) {
                    $arrive($this->manager, $leg, new TruckArrivalData(WeighbridgeReading::from(null, null, $destination, UnitOfMeasure::Kilogram), CarbonImmutable::parse('2026-09-15 08:00', 'UTC')->addMinutes($i * 10)));
                }
            }
        });
    }

    private function figure(VesselFigureKind $kind, string $tonnes, string $moisture): void
    {
        $this->tenant()->runForCompany($this->atlas, fn () => app(RecordVesselFigure::class)($this->manager, $this->operation, new VesselFigureData(
            $kind, $tonnes, UnitOfMeasure::MetricTonne, CarbonImmutable::parse('2026-09-10 10:00', 'UTC'), $kind->defaultConfidence(), $moisture,
        )));
    }

    private function url(): string
    {
        return "/operations/{$this->operation->ulid}/reconciliation";
    }

    #[Test]
    public function the_reconciliation_follows_the_evidence_from_missing_to_provisional_to_final(): void
    {
        $this->actingAs($this->manager)->get($this->url())->assertOk()
            ->assertSee('data-missing', false)->assertSee(__('reconciliation.missing.bill_of_lading'))->assertDontSee('data-run', false);

        $this->setUpCommercialTerms();
        $this->trips();
        $this->figure(VesselFigureKind::BillOfLading, '18500', '9.10');
        $this->figure(VesselFigureKind::LoadDraftSurvey, '18526.4', '9.10');

        $this->actingAs($this->manager)->get($this->url())->assertOk()
            ->assertSee('data-stage="provisional"', false)
            ->assertSeeInOrder(['data-headline', __('reconciliation.comparisons.destination_vs_weighbridge'), 'data-variance'], false)
            ->assertSee('-1.090 t', false)
            ->assertSee(__('reconciliation.notes.discharge_in_progress'))
            ->assertSee('data-leg-row', false);

        $this->actingAs($this->manager)->post($this->url())->assertRedirect($this->url())->assertSessionHas('status', __('reconciliation.flash.saved'));
        $this->actingAs($this->manager)->post($this->url())->assertSessionHas('status', __('reconciliation.flash.unchanged'));
        $this->assertSame(1, $this->tenant()->runForCompany($this->atlas, fn () => ReconciliationRun::query()->count()));

        $this->figure(VesselFigureKind::DischargeDraftSurvey, '18410.2', '9.35');
        $this->actingAs($this->manager)->get($this->url())->assertOk()
            ->assertSee('data-stage="final"', false)
            ->assertSee('data-stale', false)
            ->assertSee('$13,134.21', false);

        $this->actingAs($this->manager)->post($this->url())->assertSessionHas('status', __('reconciliation.flash.saved'));
        $run = $this->tenant()->runForCompany($this->atlas, fn () => ReconciliationRun::query()->latest('id')->firstOrFail());
        $this->assertSame(ReconciliationStage::Final, $run->stage);
        $this->assertSame('-127653.700', $run->variance_base);
        $this->assertSame('-0.7591', $run->variance_pct);
        $this->assertFalse($run->within_tolerance);
        $this->assertSame(['13134.2082', 'USD'], [$run->exposure_amount, $run->exposure_currency]);
        $this->assertSame(DataConfidence::Surveyor, $run->confidence);

        // The stored fingerprint is reproducible from current evidence.
        $live = $this->tenant()->runForCompany($this->atlas, fn () => app(ReconciliationEngine::class)->reconcile($this->operation->fresh() ?? $this->operation));
        $this->assertSame($run->fingerprint, $live->fingerprint());
        $this->assertCount(2, $this->auditEntries(AuditEvent::ReconciliationRun));

        $this->actingAs($this->manager)->get($this->url())->assertOk()->assertDontSee('data-stale', false)->assertSee(substr($run->fingerprint, 0, 12));
    }

    #[Test]
    public function the_purchase_price_is_preferred_and_a_sales_price_fallback_is_disclosed(): void
    {
        $this->trips();
        $engine = app(ReconciliationEngine::class);

        $this->tenant()->runForCompany($this->atlas, function () use ($engine): void {
            $party = fn (string $name, CounterpartyType $type) => tap(Counterparty::factory()->create(['name' => $name]), fn (Counterparty $c) => (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $c->id, 'type' => $type])->save());
            $save = app(SaveContract::class);
            $link = app(LinkContractToOperation::class);

            $link->link($this->manager, $save(new ContractData(type: ContractType::Purchase, reference: 'PC-F', status: ContractStatus::Active, counterparty: $party('Supplier', CounterpartyType::Supplier),
                priceBasis: PriceBasis::Formula, priceFormula: 'API2 index + 3.50 USD')), $this->operation);
            $this->assertNull($engine->reconcile($this->operation)->financialExposure);
            $this->assertContains('formula_price_not_valued', $engine->reconcile($this->operation)->notes);

            $link->link($this->manager, $save(new ContractData(type: ContractType::Sales, reference: 'SC-1', status: ContractStatus::Active, counterparty: $party('Buyer', CounterpartyType::Buyer),
                priceBasis: PriceBasis::Fixed, unitPrice: '132.50', priceCurrency: 'EUR', priceUnit: UnitOfMeasure::MetricTonne)), $this->operation);
            $result = $engine->reconcile($this->operation);
            // 1,090 kg shortage on delivered trips, no tolerance profile → whole shortage valued: 1.09 t × 132.50
            $this->assertSame(['144.4250', 'EUR'], [$result->financialExposure?->toStorage(), $result->financialExposure?->currency]);
            $this->assertContains('valued_at_sales_price', $result->notes);
            $this->assertNotContains('formula_price_not_valued', $result->notes);
        });
    }

    #[Test]
    public function access_follows_reconciliation_permissions_and_tenants(): void
    {
        $this->trips();

        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get($this->url())->assertForbidden();

        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $this->actingAs($executive)->get($this->url())->assertOk()->assertDontSee('data-run', false);
        $this->actingAs($executive)->post($this->url())->assertForbidden();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get($this->url())->assertNotFound();
        $this->actingAs($intruder)->post($this->url())->assertNotFound();
        $this->assertSame(0, $this->tenant()->runForCompany($this->atlas, fn () => ReconciliationRun::query()->count()));
    }

    #[Test]
    public function cargo_without_an_installed_strategy_says_so(): void
    {
        $gasoil = $this->operationFor($this->atlas, 'Gasoil');

        $this->actingAs($this->manager)->get("/operations/{$gasoil->ulid}/reconciliation")->assertOk()
            ->assertSee(__('reconciliation.unavailable', ['strategy' => __('reconciliation.strategies.liquid_volume')]));
        $this->actingAs($this->manager)->post("/operations/{$gasoil->ulid}/reconciliation")->assertSessionHasErrors('reconciliation');
    }
}
