<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Logistics\Actions\RecordTruckArrival;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckArrivalData;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Actions\AttachVesselToOperation;
use App\Domain\Operation\Actions\SaveOperation;
use App\Domain\Operation\Actions\TransitionOperation;
use App\Domain\Operation\DTOs\OperationData;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\OperationVessel;
use App\Models\Port;
use App\Models\TransportAsset;
use App\Models\User;
use App\Models\Vessel;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * One sale, two ships: 23,000 t of steam coal delivered by the MV Toros and the MV Kilikya into the
 * same yard. Each vessel has her own bill of lading and her own trucks, so the operation screen can
 * show ship → truck → destination per vessel — and where the difference sits.
 *
 * The figures are fixed, not random: the demo is supposed to tell the same story every time.
 */
class DemoSplitCargoSeeder extends Seeder
{
    /**
     * Each ship's parcel as the papers have it, what her trucks actually weighed out of the port, and
     * how often one of them lost a little on the road. Fixed, not random: the demo tells the same
     * story every time, and the story is that the Toros came up short and the Kilikya did not.
     *
     * @var array<string, array{bl: string, weighed: int, loss_every: int, loss: int}>
     */
    private const array PARCELS = [
        'MV Toros' => ['bl' => '9000', 'weighed' => 8_988_000, 'loss_every' => 5, 'loss' => 150],
        'MV Kilikya' => ['bl' => '6000', 'weighed' => 5_997_000, 'loss_every' => 23, 'loss' => 120],
    ];

    /** Tare of the demo fleet, kg. */
    private const int TARE = 14_200;

    public function run(
        SaveOperation $save,
        TransitionOperation $transition,
        AttachVesselToOperation $attach,
        RecordVesselFigure $figure,
        RecordTruckLoad $load,
        RecordTruckArrival $arrive,
        TenantContext $tenant,
    ): void {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $operations = User::query()->where('email', 'operations@atlas-commodities.test')->sole();
        $field = User::query()->where('email', 'field@atlas-commodities.test')->sole();

        $tenant->runForCompany($atlas, function () use ($save, $transition, $attach, $figure, $load, $arrive, $operations, $field): void {
            $party = fn (string $name): Counterparty => Counterparty::query()->where('name', $name)->sole();
            $now = CarbonImmutable::now('UTC');

            $operation = $save($operations, new OperationData(
                commodity: Commodity::query()->where('name', 'Steam coal')->sole(),
                loadPort: Port::query()->where('unlocode', 'ITTAR')->sole(),
                dischargePort: Port::query()->where('unlocode', 'TRISK')->sole(),
                supplier: $party('Mediterranean Coal Trading'),
                buyer: $party('Iskenderun Steel Works'),
                agent: $party('Hatay Port Agency'),
                blQuantityValue: '15000', blQuantityUnit: UnitOfMeasure::MetricTonne, blDate: $now->subDays(9)->startOfDay(),
                laycanStart: $now->subDays(13)->startOfDay(), laycanEnd: $now->subDays(8)->startOfDay(),
                etaDischarge: $now->subDays(3)->setTime(7, 0),
                title: 'Split cargo — steam coal off two ships',
                notes: 'One sales contract, two ships. The trucks of each vessel are recorded separately so the outturn of each parcel stands on its own.',
            ));
            $trucks = TransportAsset::query()->with('carrier')->where('kind', 'truck')->orderBy('id')->get();
            $parcels = [];

            foreach (self::PARCELS as $name => $parcelData) {
                /** @var Vessel $vessel */
                $vessel = Vessel::query()->where('name', $name)->sole();
                $parcel = $attach($operations, $operation, $vessel, $name === 'MV Toros'
                    ? 'First ship alongside; discharged into the yard from hatches 1–3.'
                    : 'Second ship; berthed after the Toros sailed.');
                $parcels[$name] = $parcel;

                // Her own bill of lading — the operation's figure is these two added up.
                $figure($operations, $operation, new VesselFigureData(
                    kind: VesselFigureKind::BillOfLading,
                    quantity: $parcelData['bl'],
                    unit: UnitOfMeasure::MetricTonne,
                    measuredAt: $now->subDays(9)->setTime(10, 0),
                    confidence: DataConfidence::Confirmed,
                    operationVessel: $parcel,
                    reference: $name === 'MV Toros' ? 'BL/TOR/2026/41' : 'BL/KIL/2026/42',
                ));
            }

            // Nominating a vessel comes before arrival: the parcels are on the operation first, and only
            // then can she be reported alongside and start discharging.
            foreach ([OperationStatus::Planned, OperationStatus::Nominated, OperationStatus::Arrived, OperationStatus::Berthed, OperationStatus::Discharging] as $status) {
                $transition($operations, $operation, $status);
            }

            $departed = $now->subDays(2)->setTime(6, 30);
            $minute = 0;

            foreach (self::PARCELS as $name => $parcelData) {
                /** @var OperationVessel $parcel */
                $parcel = $parcels[$name];
                $remaining = $parcelData['weighed'];
                $index = 0;

                while ($remaining > 0) {
                    $net = min($remaining, 30_000 + ($index * 137) % 1_200);
                    $remaining -= $net;
                    /** @var TransportAsset $truck */
                    $truck = $trucks[$index % $trucks->count()];
                    $loadedAt = $departed->addMinutes($minute);
                    $minute += 4;
                    $lost = $index % $parcelData['loss_every'] === 0 ? $parcelData['loss'] : 0;

                    $leg = $load($field, $operation, new TruckLoadData(
                        vehicle: $truck->display_identifier ?? $truck->identifier,
                        reading: WeighbridgeReading::from((string) ($net + self::TARE), (string) self::TARE, null, UnitOfMeasure::Kilogram),
                        measuredAt: $loadedAt,
                        carrier: $truck->carrier,
                        operationVessel: $parcel,
                        destination: 'Iskenderun Steel Works',
                    ));

                    $arrive($field, $leg, new TruckArrivalData(
                        reading: WeighbridgeReading::from((string) ($net - $lost + self::TARE), (string) self::TARE, null, UnitOfMeasure::Kilogram),
                        measuredAt: $loadedAt->addMinutes(95),
                    ));

                    $index++;
                }
            }

            // Both ships sailed and every truck is in: the differences are final, not progress.
            $transition($operations, $operation, OperationStatus::Completed);
        });
    }
}
