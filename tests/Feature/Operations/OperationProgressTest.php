<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Logistics\Actions\CancelTransportLeg;
use App\Domain\Logistics\Actions\RecordTruckArrival;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckArrivalData;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Services\OperationProgressReport;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class OperationProgressTest extends TestCase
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

        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        $this->operation = $this->tenant()->runForCompany($this->atlas, function () use ($coal, $taranto, $iskenderun): Operation {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-PROG', 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();

            app(RecordVesselFigure::class)($this->manager, $operation, new VesselFigureData(VesselFigureKind::BillOfLading, '100', UnitOfMeasure::MetricTonne, CarbonImmutable::parse('2026-09-01 10:00', 'UTC'), DataConfidence::Confirmed));
            $supplier = Counterparty::factory()->create(['name' => 'Supplier']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $supplier->id, 'type' => CounterpartyType::Supplier])->save();
            $contract = app(SaveContract::class)(new ContractData(type: ContractType::Purchase, reference: 'PC-RATE', status: ContractStatus::Active, counterparty: $supplier, commodity: $coal,
                dischargeRate: '60', dischargeRateUnit: UnitOfMeasure::MetricTonne));
            app(LinkContractToOperation::class)->link($this->manager, $contract, $operation);

            $load = app(RecordTruckLoad::class);
            $t = fn (string $time) => CarbonImmutable::parse($time, 'UTC');
            $l1 = $load($this->manager, $operation, new TruckLoadData('31 AL 1', WeighbridgeReading::from(null, null, '30', UnitOfMeasure::MetricTonne), $t('2026-09-14 06:00')));
            app(RecordTruckArrival::class)($this->manager, $l1, new TruckArrivalData(WeighbridgeReading::from(null, null, '29.9', UnitOfMeasure::MetricTonne), $t('2026-09-14 08:00')));
            $load($this->manager, $operation, new TruckLoadData('31 AL 2', WeighbridgeReading::from(null, null, '20', UnitOfMeasure::MetricTonne), $t('2026-09-15 00:00')));
            $l3 = $load($this->manager, $operation, new TruckLoadData('31 AL 3', WeighbridgeReading::from(null, null, '25', UnitOfMeasure::MetricTonne), $t('2026-09-15 10:00')));
            app(CancelTransportLeg::class)($this->manager, $l3, 'Loaded on the wrong operation');
            $load($this->manager, $operation, new TruckLoadData('31 AL 4', WeighbridgeReading::from(null, null, '10', UnitOfMeasure::MetricTonne), $t('2026-09-15 11:00'), DataConfidence::Imported));

            return $operation;
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function progress_rate_and_completion_are_calculated_from_current_weighings(): void
    {
        $progress = $this->tenant()->runForCompany($this->atlas, fn () => app(OperationProgressReport::class)->for($this->operation));

        $this->assertSame('60000.000', $progress->discharged->toStorage(), 'Cancelled trips are excluded.');
        $this->assertSame(DataConfidence::Imported, $progress->dischargedConfidence);
        $this->assertSame([DataConfidence::Confirmed, '100000.000', '40000.000'], [$progress->referenceConfidence, $progress->reference?->toStorage(), $progress->remaining?->toStorage()]);
        $this->assertSame('60.0', $progress->progressPct?->toString());
        $this->assertSame('30000.000', $progress->last24Hours->toStorage());
        // 60 t over 30 h since the first weighing
        $this->assertSame('48000.000', $progress->averagePerDay?->toStorage());
        $this->assertSame('60000.000', $progress->requiredPerDay?->toStorage());
        $this->assertTrue($progress->isBehindRequiredRate());
        // 40 t remaining at 30 t per day = 32 h
        $this->assertSame('2026-09-16 20:00', $progress->estimatedCompletion?->format('Y-m-d H:i'));
        $this->assertSame([3, 2, 1, 2], [$progress->legs, $progress->inTransit, $progress->delivered, $progress->activeVehicles24Hours]);
        $this->assertSame('20000.000', $progress->averagePayload?->toStorage());
        $this->assertNotNull($progress->reconciliation);
    }

    #[Test]
    public function a_finished_operation_keeps_the_rate_it_discharged_at(): void
    {
        $this->tenant()->runForCompany($this->atlas, fn () => $this->operation->forceFill(['status' => OperationStatus::Completed])->save());
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-15 12:00:00', 'UTC'));

        $progress = $this->tenant()->runForCompany($this->atlas, fn () => app(OperationProgressReport::class)->for($this->operation->fresh() ?? $this->operation));

        // 60 t between the first weighing (14 Sep 06:00) and the last (15 Sep 11:00): 29 h, a month later still.
        $this->assertSame('49655.172', $progress->averagePerDay?->toStorage());
        $this->assertNull($progress->estimatedCompletion);
    }

    #[Test]
    public function the_operation_page_shows_the_panel_according_to_permissions(): void
    {
        $this->actingAs($this->manager)->get("/operations/{$this->operation->ulid}")->assertOk()
            ->assertSee('data-progress', false)
            ->assertSee('60.000 t', false)
            ->assertSee('16 Sep 23:00', false) // 20:00 UTC is 23:00 in Iskenderun
            ->assertSee('data-progress-variance', false)
            ->assertSee('data-progress-exceptions', false);

        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get("/operations/{$this->operation->ulid}")->assertOk()
            ->assertSee('data-progress', false)->assertDontSee('data-progress-variance', false)->assertDontSee('data-progress-exceptions', false);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-18 12:00:00', 'UTC'));
        $this->actingAs($this->manager)->get("/operations/{$this->operation->ulid}")->assertOk()->assertSee(__('operations.progress.no_estimate'));
    }
}
