<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Anomaly\Actions\SyncAnomalies;
use App\Domain\Anomaly\Services\AnomalyDetectionTrigger;
use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\CargoHandling;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\Incoterm;
use App\Domain\Contract\Enums\IncotermVariant;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Document\Enums\DocumentType;
use App\Domain\Finance\Actions\SaveCost;
use App\Domain\Finance\Actions\SyncDerivedCosts;
use App\Domain\Finance\DTOs\CostData;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\CostStatus;
use App\Domain\Integrations\Enums\ScreeningOutcome;
use App\Domain\Laytime\Actions\SaveLaytimeCalculation;
use App\Domain\Logistics\Actions\RecordTruckArrival;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckArrivalData;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Operation\Actions\SaveOperation;
use App\Domain\Operation\Actions\TransitionOperation;
use App\Domain\Operation\DTOs\OperationData;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Sof\Actions\RecordSofEvent;
use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Enums\PortSide;
use App\Domain\Vessel\Actions\SaveVessel;
use App\Domain\Vessel\DTOs\VesselData;
use App\Domain\Vessel\Enums\VesselType;
use App\Domain\Vessel\ValueObjects\ImoNumber;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\Driver;
use App\Models\Operation;
use App\Models\Port;
use App\Models\SanctionsScreening;
use App\Models\SofEventType;
use App\Models\TransportAsset;
use App\Models\User;
use App\Models\Vessel;
use App\Models\VesselPositionReport;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\DemoDocuments;
use Illuminate\Database\Seeder;

/**
 * The fleet on the live board: five more ships on the move around the region, each on an operation of her own so the
 * map shows the whole picture rather than two markers on one berth — one laden south of Crete, one at anchor in
 * Iskenderun roads with her laytime starting, one loading at Taranto, one just started discharging at Mersin and one
 * ballasting north through the Bosporus approach for a wheat cargo.
 *
 * Additive and idempotent: it can run on an existing demo database (`db:seed --class=DemoLiveFleetSeeder`); a vessel
 * already on file (by IMO) is reused and an operation already on file (by title) is skipped. Positions are seeded
 * records of the AIS provider's sightings, never live calls — and, as everywhere, they feed no figure.
 */
class DemoLiveFleetSeeder extends Seeder
{
    /**
     * @var list<array{vessel: array{name: string, imo: string, flag: string, mmsi: string, call_sign: string, built: int, dwt: string, gt: int, notes: string},
     *     title: string, commodity: string, from: string, to: string, supplier: string, buyer: string, owner: string|null, quantity: string,
     *     buy: string, sell: string, sale_incoterm: Incoterm, purchase_incoterm: Incoterm, handling: CargoHandling|null, purchase_variant: IncotermVariant|null, freight: string|null, refs: array{purchase: string, sales: string, charter: string|null, bl: string|null},
     *     status: OperationStatus, position: array{lat: float, lng: float, speed: float, course: float, status: string, destination: string, eta_hours: int|null, age_minutes: int}}>
     */
    private const array FLEET = [
        [
            'vessel' => ['name' => 'MV Aegean Pioneer', 'imo' => '9318747', 'flag' => 'MT', 'mmsi' => '248615000', 'call_sign' => '9HA5103', 'built' => 2005,
                'dwt' => '33600', 'gt' => 20211, 'notes' => 'Handysize, 4 × 30 t cranes with grabs.'],
            'title' => 'MV Aegean Pioneer — steam coal', 'commodity' => 'Steam coal', 'from' => 'ITTAR', 'to' => 'TRISK',
            'supplier' => 'Mediterranean Coal Trading', 'buyer' => 'Iskenderun Steel Works', 'owner' => 'Aurora Maritime', 'quantity' => '28000',
            'buy' => '96.8000', 'sell' => '137.5000', 'sale_incoterm' => Incoterm::DAP, 'purchase_incoterm' => Incoterm::FOB,
            'handling' => CargoHandling::FreeInOutStowed, 'purchase_variant' => IncotermVariant::StowedTrimmed, 'freight' => '18.4000',
            'refs' => ['purchase' => 'MCT-ATL-2026-041', 'sales' => 'ATL-ISC-2026-129', 'charter' => 'CP-AEGEAN-2026-10', 'bl' => 'TAR/ISK/1019'],
            'status' => OperationStatus::Nominated,
            // Laden, south-west of Gavdos on the way east: about 620 nm to go at 12.3 kn.
            'position' => ['lat' => 34.4000, 'lng' => 23.6000, 'speed' => 12.3, 'course' => 81.0, 'status' => 'Under way using engine', 'destination' => 'TRISK', 'eta_hours' => 52, 'age_minutes' => 18],
        ],
        [
            'vessel' => ['name' => 'MV Amanos', 'imo' => '9452036', 'flag' => 'TR', 'mmsi' => '271047812', 'call_sign' => 'TCMA4', 'built' => 2009,
                'dwt' => '25800', 'gt' => 16420, 'notes' => 'Handysize, 4 × 30 t cranes. Iron ore and coal on the Black Sea – East Mediterranean run.'],
            'title' => 'MV Amanos — iron ore fines', 'commodity' => 'Iron ore fines', 'from' => 'ROCND', 'to' => 'TRISK',
            'supplier' => 'Danubia Minerals', 'buyer' => 'Iskenderun Steel Works', 'owner' => 'Marmara Bulk Carriers', 'quantity' => '21500',
            'buy' => '86.4000', 'sell' => '124.7500', 'sale_incoterm' => Incoterm::DAP, 'purchase_incoterm' => Incoterm::FOB,
            'handling' => CargoHandling::FreeInOutStowed, 'purchase_variant' => null, 'freight' => '16.9000',
            'refs' => ['purchase' => 'DNM-ATL-2026-011', 'sales' => 'ATL-ISC-2026-131', 'charter' => 'CP-AMANOS-2026-10', 'bl' => 'CND/ISK/0204'],
            'status' => OperationStatus::Arrived,
            // At anchor in Iskenderun roads, west of the coal berths, waiting for the Levant Star to finish.
            'position' => ['lat' => 36.6200, 'lng' => 35.9600, 'speed' => 0.1, 'course' => 212.0, 'status' => 'At anchor', 'destination' => 'TRISK', 'eta_hours' => null, 'age_minutes' => 42],
        ],
        [
            'vessel' => ['name' => 'MV Ionian Grace', 'imo' => '9623180', 'flag' => 'GR', 'mmsi' => '241387000', 'call_sign' => 'SVCK9', 'built' => 2013,
                'dwt' => '38200', 'gt' => 23264, 'notes' => 'Handymax, 4 × 30 t cranes, box-shaped holds.'],
            'title' => 'MV Ionian Grace — steam coal', 'commodity' => 'Steam coal', 'from' => 'ITTAR', 'to' => 'TRISK',
            'supplier' => 'Mediterranean Coal Trading', 'buyer' => 'Iskenderun Steel Works', 'owner' => 'Aurora Maritime', 'quantity' => '30000',
            'buy' => '97.2000', 'sell' => '137.9000', 'sale_incoterm' => Incoterm::DAP, 'purchase_incoterm' => Incoterm::FOB,
            'handling' => CargoHandling::Liner, 'purchase_variant' => null, 'freight' => '18.6000',
            'refs' => ['purchase' => 'MCT-ATL-2026-044', 'sales' => 'ATL-ISC-2026-135', 'charter' => 'CP-IONIAN-2026-11', 'bl' => null],
            'status' => OperationStatus::Nominated,
            // Alongside the mineral quay in the Mar Grande, loading.
            'position' => ['lat' => 40.4560, 'lng' => 17.2080, 'speed' => 0.0, 'course' => 0.0, 'status' => 'Moored', 'destination' => 'TRISK', 'eta_hours' => 120, 'age_minutes' => 9],
        ],
        [
            'vessel' => ['name' => 'MV Pontic Dawn', 'imo' => '9384552', 'flag' => 'LR', 'mmsi' => '636019874', 'call_sign' => 'D5QK8', 'built' => 2007,
                'dwt' => '29700', 'gt' => 18036, 'notes' => 'Handysize, grain fitted, 4 × 30 t cranes.'],
            'title' => 'MV Pontic Dawn — wheat', 'commodity' => 'Wheat', 'from' => 'ROCND', 'to' => 'TRMER',
            'supplier' => 'Pontus Agri Trading', 'buyer' => 'Çukurova Flour Mills', 'owner' => null, 'quantity' => '24000',
            'buy' => '251.0000', 'sell' => '264.5000', 'sale_incoterm' => Incoterm::DAP, 'purchase_incoterm' => Incoterm::CFR,
            'handling' => null, 'purchase_variant' => null, 'freight' => null,
            'refs' => ['purchase' => 'PAT-ATL-2026-023', 'sales' => 'ATL-CUK-2026-009', 'charter' => null, 'bl' => 'CND/MER/0311'],
            'status' => OperationStatus::Discharging,
            // Alongside at Mersin, discharging into trucks for the mill at Tarsus.
            'position' => ['lat' => 36.7880, 'lng' => 34.6500, 'speed' => 0.0, 'course' => 0.0, 'status' => 'Moored', 'destination' => 'TRMER', 'eta_hours' => null, 'age_minutes' => 26],
        ],
        [
            'vessel' => ['name' => 'MV Bosphorus Light', 'imo' => '9516272', 'flag' => 'MH', 'mmsi' => '538007312', 'call_sign' => 'V7FQ3', 'built' => 2011,
                'dwt' => '32100', 'gt' => 19870, 'notes' => 'Handysize, grain fitted, gearless holds with 4 × 30 t cranes.'],
            'title' => 'MV Bosphorus Light — wheat', 'commodity' => 'Wheat', 'from' => 'RUNVS', 'to' => 'TRMER',
            'supplier' => 'Pontus Agri Trading', 'buyer' => 'Çukurova Flour Mills', 'owner' => 'Marmara Bulk Carriers', 'quantity' => '25000',
            'buy' => '238.0000', 'sell' => '262.0000', 'sale_incoterm' => Incoterm::DAP, 'purchase_incoterm' => Incoterm::FOB,
            'handling' => CargoHandling::Liner, 'purchase_variant' => null, 'freight' => '15.8000',
            'refs' => ['purchase' => 'PAT-ATL-2026-026', 'sales' => 'ATL-CUK-2026-011', 'charter' => 'CP-BOSPHORUS-2026-11', 'bl' => null],
            'status' => OperationStatus::Planned,
            // In ballast, just out of the Bosporus heading north-east for Novorossiysk.
            'position' => ['lat' => 41.3050, 'lng' => 29.2100, 'speed' => 11.6, 'course' => 42.0, 'status' => 'Under way using engine', 'destination' => 'RUNVS', 'eta_hours' => 44, 'age_minutes' => 130],
        ],
    ];

    public function run(TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();

        $tenant->runForCompany($atlas, function () use ($atlas): void {
            $now = CarbonImmutable::now('UTC')->startOfMinute();
            $added = [];

            AnomalyDetectionTrigger::paused(function () use ($atlas, $now, &$added): void {
                foreach (self::FLEET as $spec) {
                    if (Operation::query()->where('title', $spec['title'])->exists()) {
                        continue;
                    }
                    $added[] = $this->operation($atlas, $spec, $now);
                }
            });

            foreach ($added as $operation) {
                app(SyncAnomalies::class)($operation);
            }
        });
    }

    /**
     * @param  array{vessel: array{name: string, imo: string, flag: string, mmsi: string, call_sign: string, built: int, dwt: string, gt: int, notes: string},
     *     title: string, commodity: string, from: string, to: string, supplier: string, buyer: string, owner: string|null, quantity: string,
     *     buy: string, sell: string, sale_incoterm: Incoterm, purchase_incoterm: Incoterm, handling: CargoHandling|null, purchase_variant: IncotermVariant|null, freight: string|null, refs: array{purchase: string, sales: string, charter: string|null, bl: string|null},
     *     status: OperationStatus, position: array{lat: float, lng: float, speed: float, course: float, status: string, destination: string, eta_hours: int|null, age_minutes: int}}  $spec
     */
    private function operation(Company $atlas, array $spec, CarbonImmutable $now): Operation
    {
        $operations = $this->user('operations');
        $commercial = $this->user('commercial');
        $vessel = $this->vessel($spec['vessel']);
        $commodity = Commodity::query()->where('name', $spec['commodity'])->sole();
        $loadPort = Port::query()->where('unlocode', $spec['from'])->sole();
        $dischargePort = Port::query()->where('unlocode', $spec['to'])->sole();
        [$loaded, $arrival] = $this->timeline($spec['status'], $now, $spec['position']['eta_hours']);

        $operation = app(SaveOperation::class)($operations, new OperationData(
            commodity: $commodity, loadPort: $loadPort, dischargePort: $dischargePort, vessel: $vessel,
            supplier: $this->party($spec['supplier']), buyer: $this->party($spec['buyer']), agent: $this->party('Hatay Port Agency'),
            blQuantityValue: $spec['quantity'], blQuantityUnit: UnitOfMeasure::MetricTonne, blDate: $spec['refs']['bl'] !== null ? $loaded->startOfDay() : null,
            laycanStart: $loaded->subDays(3)->startOfDay(), laycanEnd: $loaded->addDay()->startOfDay(), etaDischarge: $arrival, title: $spec['title'],
        ));

        foreach ($this->contracts($spec, $commodity, $loadPort, $dischargePort, $loaded) as $data) {
            $contract = app(SaveContract::class)($data);
            app(LinkContractToOperation::class)->link($commercial, $contract, $operation);
            DemoDocuments::forContract($commercial, $contract);
        }

        $path = match ($spec['status']) {
            OperationStatus::Planned => [OperationStatus::Planned],
            OperationStatus::Nominated => [OperationStatus::Planned, OperationStatus::Nominated],
            OperationStatus::Arrived => [OperationStatus::Planned, OperationStatus::Nominated, OperationStatus::Arrived],
            default => [OperationStatus::Planned, OperationStatus::Nominated, OperationStatus::Arrived, OperationStatus::Berthed, OperationStatus::Discharging],
        };
        foreach ($path as $status) {
            app(TransitionOperation::class)($operations, $operation, $status);
        }

        $this->statementOfFacts($operation, $spec, $now, $loaded);
        if ($spec['refs']['bl'] !== null) {
            $this->papers($operation, $spec, $vessel, $loaded, $loadPort, $dischargePort);
        }
        if ($spec['status'] === OperationStatus::Discharging) {
            $this->trucks($operation, $now);
        }
        if ($spec['status'] === OperationStatus::Arrived) {
            app(SaveLaytimeCalculation::class)($commercial, $operation, PortSide::Discharge);
        }
        $this->costs($operation, $spec, $now);
        $this->sighting($atlas, $vessel, $spec['position'], $now);

        return $operation;
    }

    /**
     * When she finished loading and when she arrives (or arrived) at the discharge port, from where she is now.
     *
     * @return array{CarbonImmutable, CarbonImmutable}
     */
    private function timeline(OperationStatus $status, CarbonImmutable $now, ?int $etaHours): array
    {
        return match ($status) {
            // Sailed 38 hours ago, arrives in $etaHours.
            OperationStatus::Nominated => $etaHours !== null && $etaHours > 100
                ? [$now->addHours(30), $now->addHours($etaHours)]
                : [$now->subHours(40), $now->addHours($etaHours ?? 48)],
            OperationStatus::Arrived => [$now->subDays(7)->setTime(12, 0), $now->subHours(9)],
            OperationStatus::Discharging => [$now->subDays(6)->setTime(9, 0), $now->subHours(30)],
            default => [$now->addDays(5)->setTime(12, 0), $now->addDays(9)->setTime(6, 0)],
        };
    }

    /**
     * @param  array{name: string, imo: string, flag: string, mmsi: string, call_sign: string, built: int, dwt: string, gt: int, notes: string}  $v
     */
    private function vessel(array $v): Vessel
    {
        $existing = Vessel::query()->where('imo_number', $v['imo'])->first();
        if ($existing !== null) {
            return $existing;
        }

        $vessel = app(SaveVessel::class)(new VesselData(
            name: $v['name'], type: VesselType::BulkCarrier, imo: ImoNumber::fromString($v['imo']),
            flagCountryCode: $v['flag'], mmsi: $v['mmsi'], callSign: $v['call_sign'], yearBuilt: $v['built'],
            deadweight: Quantity::of($v['dwt'], UnitOfMeasure::MetricTonne), grossTonnage: $v['gt'], notes: $v['notes'],
        ));

        // Screened against the same list as the rest of the fleet when she was first fixed: clear.
        $screening = new SanctionsScreening;
        $screening->forceFill([
            'company_id' => $vessel->company_id,
            'subject_type' => $vessel->getMorphClass(),
            'subject_id' => $vessel->id,
            'screened_name' => $vessel->name,
            'provider' => 'file',
            'list_version' => 'b41f7c9a2e05',
            'outcome' => ScreeningOutcome::Clear,
            'match_count' => 0,
            'matches' => null,
            'screened_by_user_id' => $this->user('owner')->id,
            'screened_at' => CarbonImmutable::now('UTC')->subDays(2),
        ])->save();

        return $vessel;
    }

    /**
     * @param  array{vessel: array<string, mixed>, title: string, commodity: string, from: string, to: string, supplier: string, buyer: string, owner: string|null, quantity: string,
     *     buy: string, sell: string, sale_incoterm: Incoterm, purchase_incoterm: Incoterm, handling: CargoHandling|null, purchase_variant: IncotermVariant|null, freight: string|null, refs: array{purchase: string, sales: string, charter: string|null, bl: string|null},
     *     status: OperationStatus, position: array<string, mixed>}  $spec
     * @return list<ContractData>
     */
    private function contracts(array $spec, Commodity $commodity, Port $loadPort, Port $dischargePort, CarbonImmutable $loaded): array
    {
        $laycanStart = $loaded->subDays(3)->startOfDay();
        $laycanEnd = $loaded->addDay()->startOfDay();
        $grain = $spec['commodity'] === 'Wheat';

        $contracts = [
            new ContractData(
                type: ContractType::Purchase, reference: $spec['refs']['purchase'], status: ContractStatus::Active, counterparty: $this->party($spec['supplier']),
                commodity: $commodity, contractDate: $loaded->subDays(40)->startOfDay(), incoterm: $spec['purchase_incoterm'], loadPort: $loadPort,
                dischargePort: $spec['purchase_incoterm'] === Incoterm::CFR ? $dischargePort : null, laycanStart: $laycanStart, laycanEnd: $laycanEnd,
                quantity: $spec['quantity'], quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '10',
                priceBasis: PriceBasis::Fixed, unitPrice: $spec['buy'], priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
                notes: $grain ? 'GAFTA terms, quality and weight final at the load port. Payment against documents.' : 'Fixed price, payment 30 days from bill of lading.',
                incotermVariant: $spec['purchase_variant'],
            ),
            new ContractData(
                type: ContractType::Sales, reference: $spec['refs']['sales'], status: ContractStatus::Active, counterparty: $this->party($spec['buyer']),
                commodity: $commodity, contractDate: $loaded->subDays(35)->startOfDay(), incoterm: $spec['sale_incoterm'], loadPort: $loadPort, dischargePort: $dischargePort,
                laycanStart: $laycanStart, laycanEnd: $laycanEnd, quantity: $spec['quantity'], quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '10',
                priceBasis: PriceBasis::Fixed, unitPrice: $spec['sell'], priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
                notes: $grain ? 'Delivered at the mill in Tarsus, seller trucks from Mersin port. Outturn weight governs.' : 'Delivered at the steel works stockyard, seller trucks from the port. Outturn weight governs.',
            ),
        ];

        if ($spec['owner'] !== null && $spec['refs']['charter'] !== null) {
            $contracts[] = new ContractData(
                type: ContractType::VoyageCharter, reference: $spec['refs']['charter'], status: ContractStatus::Active, counterparty: $this->party($spec['owner']),
                commodity: $commodity, contractDate: $loaded->subDays(25)->startOfDay(), loadPort: $loadPort, dischargePort: $dischargePort,
                laycanStart: $laycanStart, laycanEnd: $laycanEnd, quantity: $spec['quantity'], quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '5',
                dischargeRate: $grain ? '4000' : '8000', dischargeRateUnit: UnitOfMeasure::MetricTonne, laytimeBasis: LaytimeBasis::Shinc, noticeTimeHours: 6,
                demurrageRatePerDay: $grain ? '11500' : '15000', despatchRatePerDay: $grain ? '5750' : '7500', demurrageCurrency: 'USD', claimTimeBarDays: 90,
                notes: $spec['handling'] === CargoHandling::Liner
                    ? 'Gencon 94, liner terms: the owners load and discharge. Freight on bill of lading quantity, demurrage per day pro rata.'
                    : 'Gencon 94, FIOS: loading, stowing and discharge for charterers\' account. Freight on bill of lading quantity, demurrage per day pro rata.',
                cargoHandling: $spec['handling'],
            );
        }

        return $contracts;
    }

    /**
     * What has happened so far, in each port's own timeline.
     *
     * @param  array{status: OperationStatus, position: array{eta_hours: int|null}}  $spec
     */
    private function statementOfFacts(Operation $operation, array $spec, CarbonImmutable $now, CarbonImmutable $loaded): void
    {
        $port = $this->user('port');
        $events = match ($spec['status']) {
            OperationStatus::Nominated => ($spec['position']['eta_hours'] ?? 0) > 100
                // Still loading: arrived yesterday, alongside overnight, loading since this morning.
                ? [['arrived_roads', PortSide::Load, $now->subHours(30), null], ['nor_tendered', PortSide::Load, $now->subHours(29), null],
                    ['all_fast', PortSide::Load, $now->subHours(20), null], ['commenced_cargo', PortSide::Load, $now->subHours(18), null]]
                : [['arrived_roads', PortSide::Load, $loaded->subHours(60), null], ['nor_tendered', PortSide::Load, $loaded->subHours(59), null],
                    ['commenced_cargo', PortSide::Load, $loaded->subHours(46), null], ['completed_cargo', PortSide::Load, $loaded, null],
                    ['sailed', PortSide::Load, $loaded->addHours(2), null]],
            OperationStatus::Arrived => [['completed_cargo', PortSide::Load, $loaded, null], ['sailed', PortSide::Load, $loaded->addHours(3), null],
                ['arrived_roads', PortSide::Discharge, $now->subHours(9), null], ['anchored', PortSide::Discharge, $now->subHours(9)->addMinutes(10), null],
                ['nor_tendered', PortSide::Discharge, $now->subHours(9)->addMinutes(20), null]],
            OperationStatus::Discharging => [['completed_cargo', PortSide::Load, $loaded, null], ['sailed', PortSide::Load, $loaded->addHours(4), null],
                ['arrived_roads', PortSide::Discharge, $now->subHours(30), null], ['nor_tendered', PortSide::Discharge, $now->subHours(30)->addMinutes(20), null],
                ['all_fast', PortSide::Discharge, $now->subHours(9), null], ['commenced_cargo', PortSide::Discharge, $now->subHours(6), null]],
            default => [],
        };

        foreach ($events as [$code, $side, $at, $end]) {
            $type = SofEventType::query()->whereNull('company_id')->where('code', $code)->sole();
            app(RecordSofEvent::class)($port, $operation, new SofEventData($type, $side, $at, $end, DataConfidence::Confirmed));
        }
    }

    /**
     * The bill of lading and the load port draft survey, for ships that have finished loading.
     *
     * @param  array{quantity: string, commodity: string, refs: array{bl: string|null}, vessel: array{name: string}}  $spec
     */
    private function papers(Operation $operation, array $spec, Vessel $vessel, CarbonImmutable $loaded, Port $loadPort, Port $dischargePort): void
    {
        $operations = $this->user('operations');
        $bl = (string) $spec['refs']['bl'];
        $survey = (string) BigDecimal::of($spec['quantity'])->multipliedBy('1.0014')->toScale(3, RoundingMode::HalfUp);
        $surveyRef = 'LSS-'.substr($bl, 0, 3).'-'.substr($bl, -4);

        $report = DemoDocuments::store($operations, $operation, DocumentType::DraftSurveyReport, strtolower($surveyRef).'.pdf', 'Load port draft survey '.$surveyRef,
            DemoQuantitiesSeeder::surveyReport($vessel->name, $loadPort->name, $surveyRef, number_format((float) $survey, 3), $spec['commodity'] === 'Wheat' ? '12.10' : '8.80', $loaded->subHours(2)));
        $papers = DemoDocuments::store($operations, $operation, DocumentType::BillOfLading, 'bl-'.strtolower(str_replace('/', '-', $bl)).'.pdf', 'Bill of lading '.$bl,
            DemoQuantitiesSeeder::billOfLading($vessel->name, $bl, number_format((int) $spec['quantity']), $loaded, $loadPort->name, $dischargePort->name.', Türkiye', $spec['commodity'].' in bulk'));

        app(RecordVesselFigure::class)($operations, $operation, new VesselFigureData(kind: VesselFigureKind::LoadDraftSurvey, quantity: $survey, unit: UnitOfMeasure::MetricTonne,
            measuredAt: $loaded->subHours(2), confidence: DataConfidence::Surveyor, surveyor: $this->party('Levant Survey Services'), sourceDocument: $report, reference: $surveyRef));
        app(RecordVesselFigure::class)($operations, $operation, new VesselFigureData(kind: VesselFigureKind::BillOfLading, quantity: $spec['quantity'], unit: UnitOfMeasure::MetricTonne,
            measuredAt: $loaded, confidence: DataConfidence::Confirmed, sourceDocument: $papers, reference: $bl));
    }

    /**
     * The first trucks out of Mersin port for the mill at Tarsus, about 30 km inland: every twelve minutes since
     * discharge commenced, the last few still on the road.
     */
    private function trucks(Operation $operation, CarbonImmutable $now): void
    {
        $field = $this->user('field');
        $trucks = TransportAsset::query()->with('carrier')->where('kind', 'truck')->orderBy('id')->get();
        $drivers = Driver::query()->orderBy('id')->get();
        $departed = $now->subHours(6)->addMinutes(25);

        for ($i = 0; $departed->lessThan($now->subMinutes(10)); $i++) {
            /** @var TransportAsset $truck */
            $truck = $trucks[($i + 5) % $trucks->count()];
            /** @var Driver $driver */
            $driver = $drivers[($i + 5) % $drivers->count()];
            $tare = 14_000 + ($i * 67) % 800;
            $net = 29_800 + ($i * 251) % 2_100;
            $leg = app(RecordTruckLoad::class)($field, $operation, new TruckLoadData(
                vehicle: (string) $truck->display_identifier,
                reading: WeighbridgeReading::from((string) ($tare + $net), (string) $tare, null, UnitOfMeasure::Kilogram),
                measuredAt: $departed,
                carrier: $truck->carrier,
                driver: $driver,
                ticketNumber: sprintf('MER-P-%05d', 300 + $i),
                destination: 'Çukurova Flour Mills, Tarsus',
            ));
            $arrived = $departed->addMinutes(55 + ($i * 7) % 20);
            if ($arrived->lessThan($now)) {
                app(RecordTruckArrival::class)($field, $leg, new TruckArrivalData(
                    reading: WeighbridgeReading::from((string) ($tare + $net - ($i * 13) % 50), (string) $tare, null, UnitOfMeasure::Kilogram),
                    measuredAt: $arrived,
                    ticketNumber: sprintf('CUK-D-%05d', 300 + $i),
                ));
            }
            $departed = $departed->addMinutes(12);
        }
    }

    /**
     * What is already booked for ships that have loaded: the freight on the bill of lading, the cargo insurance a
     * delivered sale needs, and — once she is in port — the stevedores and the haulage we expect to pay.
     *
     * @param  array{status: OperationStatus, quantity: string, freight: string|null, owner: string|null, sell: string, refs: array{bl: string|null}}  $spec
     */
    private function costs(Operation $operation, array $spec, CarbonImmutable $now): void
    {
        if ($spec['refs']['bl'] === null) {
            return; // not loaded yet: nothing is owed
        }
        $finance = $this->user('finance');
        $tonnes = BigDecimal::of($spec['quantity']);
        $book = fn (CostCategory $category, CostStatus $status, string $description, BigDecimal $amount, string $counterparty) => app(SaveCost::class)($finance, $operation, new CostData(
            category: $category, status: $status, description: $description, amount: (string) $amount->toScale(4, RoundingMode::HalfUp), currency: 'USD',
            incurredOn: $now->subDay()->startOfDay(), counterparty: $this->party($counterparty),
        ));

        if ($spec['freight'] !== null && $spec['owner'] !== null) {
            $book(CostCategory::Freight, CostStatus::Confirmed, sprintf('Voyage charter freight, %s t at %s USD/t', number_format((int) $spec['quantity']), rtrim(rtrim($spec['freight'], '0'), '.')),
                $tonnes->multipliedBy($spec['freight']), $spec['owner']);
        }
        $book(CostCategory::Insurance, CostStatus::Confirmed, 'Cargo insurance to destination, ICC (A), 110 % of value', $tonnes->multipliedBy($spec['sell'])->multipliedBy('0.00077'), 'Ege Freight Brokers');

        if (in_array($spec['status'], [OperationStatus::Arrived, OperationStatus::Discharging], true)) {
            $book(CostCategory::Stevedoring, CostStatus::Estimated, 'Discharge gangs (and load-port trimming where the charter is FIOS), estimate', $tonnes->multipliedBy('2.40'), 'Körfez Stevedoring');
        }
        if ($spec['status'] === OperationStatus::Arrived) {
            // Not discharging yet, so no trucks to derive it from: the tariff times the cargo.
            $book(CostCategory::InlandTransport, CostStatus::Estimated, 'Haulage port → stockyard at the 2026 tariff, estimate', $tonnes->multipliedBy('12.50'), 'Anadolu Lojistik');
        }
        if ($spec['status'] === OperationStatus::Discharging) {
            app(SyncDerivedCosts::class)($finance, $operation);
        }
    }

    /**
     * The provider's latest sighting of her, with its own timestamp.
     *
     * @param  array{lat: float, lng: float, speed: float, course: float, status: string, destination: string, eta_hours: int|null, age_minutes: int}  $p
     */
    private function sighting(Company $atlas, Vessel $vessel, array $p, CarbonImmutable $now): void
    {
        $reported = $now->subMinutes($p['age_minutes']);
        $report = new VesselPositionReport;
        $report->forceFill([
            'company_id' => $atlas->id,
            'vessel_id' => $vessel->id,
            'latitude' => $p['lat'],
            'longitude' => $p['lng'],
            'speed_knots' => $p['speed'],
            'course_degrees' => $p['course'],
            'destination' => $p['destination'],
            'navigational_status' => $p['status'],
            'eta' => $p['eta_hours'] !== null ? $now->addHours($p['eta_hours']) : null,
            'reported_at' => $reported,
            'fetched_at' => $reported->addMinutes(4),
            'provider' => 'ais',
            'created_at' => $reported,
            'updated_at' => $reported,
        ])->save();
    }

    private function user(string $mailbox): User
    {
        return User::query()->where('email', "{$mailbox}@atlas-commodities.test")->sole();
    }

    private function party(string $name): Counterparty
    {
        return Counterparty::query()->where('name', $name)->sole();
    }
}
