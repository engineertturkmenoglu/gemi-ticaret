<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\Incoterm;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Document\Enums\DocumentType;
use App\Domain\Laytime\Actions\SaveLaytimeCalculation;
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
use App\Domain\Sof\Actions\RecordSofEvent;
use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Enums\PortSide;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\Operation;
use App\Models\OperationVessel;
use App\Models\Port;
use App\Models\SofEventType;
use App\Models\TransportAsset;
use App\Models\User;
use App\Models\Vessel;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\DemoDocuments;
use Database\Seeders\Support\DemoTripImport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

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
     * @var array<string, array{bl: string, bl_ref: string, load_survey: string, load_survey_ref: string, outturn: string, outturn_ref: string, weighed: int, loss_every: int, loss: int}>
     */
    private const array PARCELS = [
        'MV Toros' => ['bl' => '9000', 'bl_ref' => 'BL/TOR/2026/41', 'load_survey' => '9012.300', 'load_survey_ref' => 'LSS-TAR-2307', 'outturn' => '8955.600', 'outturn_ref' => 'LSS-ISK-3391',
            'weighed' => 8_988_000, 'loss_every' => 5, 'loss' => 150],
        'MV Kilikya' => ['bl' => '6000', 'bl_ref' => 'BL/KIL/2026/42', 'load_survey' => '6008.900', 'load_survey_ref' => 'LSS-TAR-2309', 'outturn' => '5991.200', 'outturn_ref' => 'LSS-ISK-3394',
            'weighed' => 5_997_000, 'loss_every' => 23, 'loss' => 120],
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
            $surveyor = $party('Levant Survey Services');
            $blAt = $now->subDays(9)->setTime(10, 0);

            $this->contracts($operations, $operation, $party, $now);

            foreach (self::PARCELS as $name => $parcelData) {
                /** @var Vessel $vessel */
                $vessel = Vessel::query()->where('name', $name)->sole();
                $parcel = $attach($operations, $operation, $vessel, $name === 'MV Toros'
                    ? 'First ship alongside; discharged into the yard from hatches 1–3.'
                    : 'Second ship; berthed after the Toros sailed.');
                $parcels[$name] = $parcel;

                // Her own bill of lading — the operation's figure is these two added up — and her own load survey.
                $papers = DemoDocuments::store($operations, $operation, DocumentType::BillOfLading, Str::slug($parcelData['bl_ref']).'.pdf', 'Bill of lading '.$parcelData['bl_ref'].' ('.$name.')',
                    DemoQuantitiesSeeder::billOfLading($name, $parcelData['bl_ref'], number_format((int) $parcelData['bl']), $blAt));
                $figure($operations, $operation, new VesselFigureData(
                    kind: VesselFigureKind::BillOfLading,
                    quantity: $parcelData['bl'],
                    unit: UnitOfMeasure::MetricTonne,
                    measuredAt: $blAt,
                    confidence: DataConfidence::Confirmed,
                    operationVessel: $parcel,
                    sourceDocument: $papers,
                    reference: $parcelData['bl_ref'],
                ));
                $survey = DemoDocuments::store($operations, $operation, DocumentType::DraftSurveyReport, Str::slug($parcelData['load_survey_ref']).'.pdf', 'Load port draft survey '.$parcelData['load_survey_ref'].' ('.$name.')',
                    DemoQuantitiesSeeder::surveyReport($name, 'Taranto', $parcelData['load_survey_ref'], number_format((float) $parcelData['load_survey'], 3), '9.00', $blAt->subHours(3)));
                $figure($operations, $operation, new VesselFigureData(
                    kind: VesselFigureKind::LoadDraftSurvey, quantity: $parcelData['load_survey'], unit: UnitOfMeasure::MetricTonne,
                    measuredAt: $blAt->subHours(3), confidence: DataConfidence::Surveyor, moisturePct: '9.00',
                    operationVessel: $parcel, surveyor: $surveyor, sourceDocument: $survey, reference: $parcelData['load_survey_ref'],
                ));
            }

            // Nominating a vessel comes before arrival: the parcels are on the operation first, and only
            // then can she be reported alongside and start discharging.
            foreach ([OperationStatus::Planned, OperationStatus::Nominated, OperationStatus::Arrived, OperationStatus::Berthed, OperationStatus::Discharging] as $status) {
                $transition($operations, $operation, $status);
            }

            $departed = $now->subDays(2)->setTime(6, 30);
            $minute = 0;
            $finished = [];

            foreach (self::PARCELS as $name => $parcelData) {
                /** @var OperationVessel $parcel */
                $parcel = $parcels[$name];
                $remaining = $parcelData['weighed'];
                $index = 0;
                $rows = [];

                while ($remaining > 0) {
                    $net = min($remaining, 30_000 + ($index * 137) % 1_200);
                    $remaining -= $net;
                    /** @var TransportAsset $truck */
                    $truck = $trucks[$index % $trucks->count()];
                    $loadedAt = $departed->addMinutes($minute);
                    $minute += 4;
                    $lost = $index % $parcelData['loss_every'] === 0 ? $parcelData['loss'] : 0;
                    // One Toros truck lost the better part of a tonne on the road: the exception behind the claim.
                    if ($name === 'MV Toros' && $index === 147) {
                        $lost = 820;
                    }

                    if ($name === 'MV Kilikya') {
                        // The second ship's trucks came in as Hatay Nakliyat's spreadsheet, tagged with her parcel.
                        $rows[] = DemoTripImport::row((string) $truck->display_identifier, (string) $truck->carrier?->name, '', sprintf('KIL-IRS-%05d', 100 + $index),
                            $loadedAt, $net + self::TARE, self::TARE, sprintf('ISK-K-%05d', 100 + $index), $loadedAt->addMinutes(95), $net - $lost, sprintf('ISC-K-%05d', 100 + $index));
                    } else {
                        $leg = $load($field, $operation, new TruckLoadData(
                            vehicle: $truck->display_identifier ?? $truck->identifier,
                            reading: WeighbridgeReading::from((string) ($net + self::TARE), (string) self::TARE, null, UnitOfMeasure::Kilogram),
                            measuredAt: $loadedAt,
                            carrier: $truck->carrier,
                            operationVessel: $parcel,
                            ticketNumber: sprintf('ISK-T-%05d', 100 + $index),
                            destination: 'Iskenderun Steel Works',
                        ));

                        $arrive($field, $leg, new TruckArrivalData(
                            reading: WeighbridgeReading::from((string) ($net - $lost + self::TARE), (string) self::TARE, null, UnitOfMeasure::Kilogram),
                            measuredAt: $loadedAt->addMinutes(95),
                            ticketNumber: sprintf('ISC-T-%05d', 100 + $index),
                        ));
                    }

                    $index++;
                }
                if ($rows !== []) {
                    DemoTripImport::run(User::query()->where('email', 'logistics@atlas-commodities.test')->sole(), $operation, 'hatay-nakliyat-kilikya.csv', $rows, parcel: $parcel);
                }
                $finished[$name] = $departed->addMinutes($minute);
                // The Kilikya berthed three hours after the Toros sailed.
                $minute += 180;
            }

            $this->statementOfFacts($operation, $now->subDays(3)->setTime(7, 0), $departed, $finished);
            $this->outturn($operations, $operation, $parcels, $surveyor, $finished);

            // Both ships sailed and every truck is in: the differences are final, not progress.
            $transition($operations, $operation, OperationStatus::Completed);
            app(SaveLaytimeCalculation::class)(User::query()->where('email', 'commercial@atlas-commodities.test')->sole(), $operation, PortSide::Discharge);
        });
    }

    /**
     * One sale and one purchase for both ships. No charter party is linked: each ship was fixed on her own, and the
     * laytime that matters to the result is the buyer's, under the sales contract.
     *
     * @param  callable(string): Counterparty  $party
     */
    private function contracts(User $operations, Operation $operation, callable $party, CarbonImmutable $now): void
    {
        $commercial = User::query()->where('email', 'commercial@atlas-commodities.test')->sole();
        $coal = Commodity::query()->where('name', 'Steam coal')->sole();
        $taranto = Port::query()->where('unlocode', 'ITTAR')->sole();
        $iskenderun = Port::query()->where('unlocode', 'TRISK')->sole();

        foreach ([
            new ContractData(
                type: ContractType::Sales, reference: 'ATL-ISC-2026-118', status: ContractStatus::Active, counterparty: $party('Iskenderun Steel Works'),
                laycanStart: $now->subDays(13)->startOfDay(), laycanEnd: $now->subDays(8)->startOfDay(),
                notes: 'Delivered at the steel works stockyard, 15,000 t in one or two vessels at seller\'s option; the seller trucks from the port. Laytime runs once from the first NOR to the last completion. Outturn weight governs.',
                commodity: $coal, contractDate: $now->subDays(50)->startOfDay(), incoterm: Incoterm::DAP, loadPort: $taranto, dischargePort: $iskenderun,
                quantity: '15000', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '5',
                priceBasis: PriceBasis::Fixed, unitPrice: '136.7500', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
                dischargeRate: '10000', dischargeRateUnit: UnitOfMeasure::MetricTonne, laytimeBasis: LaytimeBasis::Shinc, noticeTimeHours: 6,
                demurrageRatePerDay: '16000', despatchRatePerDay: '8000', demurrageCurrency: 'USD', claimTimeBarDays: 90,
            ),
            new ContractData(
                type: ContractType::Purchase, reference: 'MCT-ATL-2026-035', status: ContractStatus::Active, counterparty: $party('Mediterranean Coal Trading'),
                laycanStart: $now->subDays(13)->startOfDay(), laycanEnd: $now->subDays(8)->startOfDay(),
                notes: 'Spot purchase, two liftings. Fixed price, payment 30 days from each bill of lading.',
                commodity: $coal, contractDate: $now->subDays(52)->startOfDay(), incoterm: Incoterm::FOB, loadPort: $taranto,
                quantity: '15000', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '5',
                priceBasis: PriceBasis::Fixed, unitPrice: '95.2500', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
            ),
        ] as $data) {
            $contract = app(SaveContract::class)($data);
            app(LinkContractToOperation::class)->link($commercial, $contract, $operation);
            DemoDocuments::forContract($commercial, $contract);
        }
    }

    /**
     * One timeline for the berth: the Toros arrives, discharges and sails; the Kilikya waits at anchor, berths three
     * hours later and completes. Laytime counts from the first notice to the last completion.
     *
     * @param  array<string, CarbonImmutable>  $finished
     */
    private function statementOfFacts(Operation $operation, CarbonImmutable $arrived, CarbonImmutable $commenced, array $finished): void
    {
        $port = User::query()->where('email', 'port@atlas-commodities.test')->sole();
        $type = fn (string $code): SofEventType => SofEventType::query()->whereNull('company_id')->where('code', $code)->sole();
        $toros = $finished['MV Toros'];
        $kilikya = $finished['MV Kilikya'];

        foreach ([
            ['arrived_roads', $arrived, null, 'MV Toros'],
            ['nor_tendered', $arrived->addMinutes(20), null, 'MV Toros'],
            ['nor_accepted', $arrived->addHours(4), null, 'MV Toros'],
            ['all_fast', $commenced->subHours(3), null, 'MV Toros'],
            ['commenced_cargo', $commenced->subMinutes(30), null, 'MV Toros'],
            ['sailed', $toros->addMinutes(40), null, 'MV Toros, discharge completed'],
            ['awaiting_berth', $arrived->addHours(10), $toros->addHours(2), 'MV Kilikya at anchor, waiting for the Toros to sail'],
            ['all_fast', $toros->addHours(2)->addMinutes(30), null, 'MV Kilikya'],
            ['completed_cargo', $kilikya, null, 'MV Kilikya, last hatch'],
        ] as [$code, $at, $end, $remarks]) {
            app(RecordSofEvent::class)($port, $operation, new SofEventData($type($code), PortSide::Discharge, $at, $end, DataConfidence::Confirmed, remarks: $remarks));
        }
    }

    /**
     * Each ship's discharge draft survey, read after her last hatch.
     *
     * @param  array<string, OperationVessel>  $parcels
     * @param  array<string, CarbonImmutable>  $finished
     */
    private function outturn(User $operations, Operation $operation, array $parcels, Counterparty $surveyor, array $finished): void
    {
        foreach (self::PARCELS as $name => $parcelData) {
            $at = $finished[$name]->addMinutes(20);
            $report = DemoDocuments::store($operations, $operation, DocumentType::DraftSurveyReport, Str::slug($parcelData['outturn_ref']).'.pdf', 'Discharge port draft survey '.$parcelData['outturn_ref'].' ('.$name.')',
                DemoQuantitiesSeeder::surveyReport($name, 'Iskenderun', $parcelData['outturn_ref'], number_format((float) $parcelData['outturn'], 3), '9.20', $at));
            app(RecordVesselFigure::class)($operations, $operation, new VesselFigureData(
                kind: VesselFigureKind::DischargeDraftSurvey, quantity: $parcelData['outturn'], unit: UnitOfMeasure::MetricTonne,
                measuredAt: $at, confidence: DataConfidence::Surveyor, moisturePct: '9.20',
                operationVessel: $parcels[$name], surveyor: $surveyor, sourceDocument: $report, reference: $parcelData['outturn_ref'],
            ));
        }
    }
}
