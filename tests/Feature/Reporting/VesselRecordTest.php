<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\Services\QuantityFormatter;
use App\Domain\Operation\Actions\AttachVesselToOperation;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reporting\Services\VesselRecordReport;
use App\Domain\Reporting\ValueObjects\VesselRecord;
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
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A vessel's record is her operations added up, read through the services that own each figure — and what it
 * earned is only gathered for someone who may see money.
 */
final class VesselRecordTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $owner;

    private Vessel $aurora;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create(['reporting_currency' => 'USD']);
        $this->owner = $this->memberWithRole($this->atlas, SystemRole::Owner);

        $this->tenant()->runForCompany($this->atlas, function (): void {
            [$coal, $taranto, $iskenderun] = [
                Commodity::query()->withoutGlobalScopes()->where('name', 'Steam coal')->sole(),
                Port::query()->withoutGlobalScopes()->where('unlocode', 'ITTAR')->sole(),
                Port::query()->withoutGlobalScopes()->where('unlocode', 'TRISK')->sole(),
            ];

            $this->aurora = Vessel::query()->create(['name' => 'MV Aurora', 'vessel_type' => VesselType::BulkCarrier, 'imo_number' => '9123453']);
            $other = Vessel::query()->create(['name' => 'MV Levant Star', 'vessel_type' => VesselType::BulkCarrier]);

            $carrier = Counterparty::factory()->create(['name' => 'Anadolu Lojistik']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $carrier->id, 'type' => CounterpartyType::Carrier])->save();

            $voyage = function (Vessel $vessel, string $reference, OperationStatus $status, string $bl) use ($coal, $taranto, $iskenderun, $carrier): Operation {
                $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
                $operation->forceFill(['reference' => $reference, 'vessel_id' => $vessel->id, 'status' => $status, 'status_changed_at' => now()])->save();
                // She is on the operation as a parcel, which is what makes it one of her voyages.
                app(AttachVesselToOperation::class)($this->owner, $operation, $vessel);

                app(RecordVesselFigure::class)($this->owner, $operation, new VesselFigureData(
                    VesselFigureKind::BillOfLading, $bl, UnitOfMeasure::MetricTonne,
                    CarbonImmutable::parse('2026-09-10 08:00', 'UTC'), DataConfidence::Confirmed));

                app(RecordTruckLoad::class)($this->owner, $operation, new TruckLoadData(
                    '31 AL '.substr($reference, -1), WeighbridgeReading::from(null, null, '30', UnitOfMeasure::MetricTonne),
                    CarbonImmutable::parse('2026-09-16 06:00', 'UTC'), carrier: $carrier));

                return $operation;
            };

            $voyage($this->aurora, 'OP-A-1', OperationStatus::Discharging, '18500');
            $voyage($this->aurora, 'OP-A-2', OperationStatus::Completed, '12000');
            $voyage($other, 'OP-B-1', OperationStatus::Discharging, '9000');
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function record(bool $withMoney = true): VesselRecord
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => app(VesselRecordReport::class)->for($this->aurora->fresh(), $withMoney));
    }

    #[Test]
    public function the_record_counts_her_voyages_and_nobody_elses(): void
    {
        $record = $this->record();

        $this->assertSame(2, $record->voyageCount);
        $this->assertSame(1, $record->activeCount, 'One is still discharging, one is finished.');
        $this->assertSame(['OP-A-2', 'OP-A-1'], array_column($record->voyages, 'reference'), 'Newest first.');
        $this->assertSame('30,500.000 t', $this->tenant()->runForCompany($this->atlas,
            fn () => app(QuantityFormatter::class)->format($record->cargoCarried)), '18,500 + 12,000 t.');
        $this->assertSame('ITTAR → TRISK', $record->voyages[0]['route']);
        // Unknown plates raise their own exception, so the total is whatever her voyages actually carry —
        // and the headline must equal the sum of the rows beneath it.
        $this->assertSame(array_sum(array_column($record->voyages, 'exceptions')), $record->openExceptions);
        $this->assertNotNull($record->cleanShare());
    }

    #[Test]
    public function money_is_only_gathered_for_someone_who_may_see_it(): void
    {
        $withMoney = $this->record(true);
        $this->assertTrue($withMoney->showsMoney);
        $this->assertSame('0.0000', $withMoney->laytimeNet()->toStorage(), 'No laytime calculation has been saved.');

        $without = $this->record(false);
        $this->assertFalse($without->showsMoney);
        $this->assertSame(2, $without->voyageCount, 'The sailing record is still there.');
        $this->assertSame('0.0000', $without->claimed->toStorage(), 'Claim amounts are not gathered at all.');
    }

    #[Test]
    public function the_screen_shows_the_record_to_operations_and_the_money_only_to_finance(): void
    {
        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->actingAs($operations)->get("/vessels/{$this->aurora->ulid}")->assertOk()
            ->assertSee('data-voyage="OP-A-1"', false)
            ->assertSee(__('vessels.record.title'))
            ->assertDontSee('data-record-result', false);

        $this->actingAs($this->owner)->get("/vessels/{$this->aurora->ulid}")->assertOk()
            ->assertSee('data-record-laytime', false)
            ->assertSee('data-record-result', false)
            ->assertSee('30,500.000 t');

        // A reader with no operations rights sees the vessel, not her voyages.
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get("/vessels/{$this->aurora->ulid}")->assertForbidden();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get("/vessels/{$this->aurora->ulid}")->assertNotFound();
    }
}
