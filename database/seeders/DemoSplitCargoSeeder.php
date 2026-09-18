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
     * Trucks off each ship: plate index, net out of the port (kg), net at the site (kg) or null while
     * still in transit. The losses are small and deliberate — a 0.5 % shortfall on one ship and almost
     * nothing on the other is exactly the comparison a trader wants.
     *
     * @var array<string, list<array{int, int, int|null}>>
     */
    private const array TRUCKS = [
        'MV Toros' => [
            [0, 30_600, 30_600], [1, 31_200, 30_780], [2, 30_100, 29_640],
            [3, 31_450, 31_450], [4, 30_900, 30_380], [5, 31_050, 31_050],
            [6, 30_400, 29_930], [7, 31_300, 31_300], [8, 30_750, null],
        ],
        'MV Kilikya' => [
            [9, 30_200, 30_200], [10, 31_100, 31_060], [11, 30_800, 30_800],
            [12, 31_000, 30_960], [13, 30_500, null],
        ],
    ];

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
                blQuantityValue: '23000', blQuantityUnit: UnitOfMeasure::MetricTonne, blDate: $now->subDays(9)->startOfDay(),
                laycanStart: $now->subDays(13)->startOfDay(), laycanEnd: $now->subDays(8)->startOfDay(),
                etaDischarge: $now->subDays(3)->setTime(7, 0),
                title: 'Split cargo — steam coal off two ships',
                notes: 'One sales contract, two ships. The trucks of each vessel are recorded separately so the outturn of each parcel stands on its own.',
            ));
            $trucks = TransportAsset::query()->with('carrier')->where('kind', 'truck')->orderBy('id')->get();
            $parcels = [];

            foreach (['MV Toros' => '14000', 'MV Kilikya' => '9000'] as $name => $tonnes) {
                /** @var Vessel $vessel */
                $vessel = Vessel::query()->where('name', $name)->sole();
                $parcel = $attach($operations, $operation, $vessel, $name === 'MV Toros'
                    ? 'First ship alongside; discharged into the yard from hatches 1–3.'
                    : 'Second ship; berthed after the Toros sailed.');
                $parcels[$name] = $parcel;

                // Her own bill of lading — the operation's figure is these two added up.
                $figure($operations, $operation, new VesselFigureData(
                    kind: VesselFigureKind::BillOfLading,
                    quantity: $tonnes,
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
            foreach (self::TRUCKS as $name => $rows) {
                /** @var OperationVessel $parcel */
                $parcel = $parcels[$name];
                foreach ($rows as $index => [$truckIndex, $out, $in]) {
                    /** @var TransportAsset $truck */
                    $truck = $trucks[$truckIndex % $trucks->count()];
                    $loadedAt = $departed->addMinutes(55 * $index + ($name === 'MV Kilikya' ? 600 : 0));

                    $leg = $load($field, $operation, new TruckLoadData(
                        vehicle: $truck->display_identifier ?? $truck->identifier,
                        reading: WeighbridgeReading::from((string) ($out + 14_200), '14200', null, UnitOfMeasure::Kilogram),
                        measuredAt: $loadedAt,
                        carrier: $truck->carrier,
                        operationVessel: $parcel,
                        destination: 'Iskenderun Steel Works',
                    ));

                    if ($in !== null) {
                        $arrive($field, $leg, new TruckArrivalData(
                            reading: WeighbridgeReading::from((string) ($in + 14_200), '14200', null, UnitOfMeasure::Kilogram),
                            measuredAt: $loadedAt->addMinutes(95),
                        ));
                    }
                }
            }
        });
    }
}
