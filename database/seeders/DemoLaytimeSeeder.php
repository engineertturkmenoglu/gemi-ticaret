<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Cases\Actions\OpenCase;
use App\Domain\Cases\Actions\TransitionCase;
use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Services\CaseDraftFactory;
use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\Incoterm;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Document\Enums\DocumentType;
use App\Domain\Finance\Actions\SyncDerivedCosts;
use App\Domain\Laytime\Actions\AddLaytimeOverride;
use App\Domain\Laytime\Actions\SaveLaytimeCalculation;
use App\Domain\Laytime\Enums\LaytimeEffect;
use App\Domain\Laytime\Enums\LaytimeOverrideField;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Actions\SaveOperation;
use App\Domain\Operation\Actions\TransitionOperation;
use App\Domain\Operation\DTOs\OperationData;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\Actions\RunReconciliation;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Sof\Actions\RecordSofEvent;
use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Enums\PortSide;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\Driver;
use App\Models\Operation;
use App\Models\Port;
use App\Models\SofEventType;
use App\Models\TransportAsset;
use App\Models\User;
use App\Models\Vessel;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\DemoClock;
use Database\Seeders\Support\DemoDocuments;
use Database\Seeders\Support\DemoTripImport;
use Illuminate\Database\Seeder;

/**
 * Laytime and demurrage story: MV Aurora's charter laytime (running on demurrage, with one shifting period taken out
 * under clause 6 of the charter party), the MV Levant Star's first day alongside, and MV Ege Trader — a coal cargo
 * completed about 80 days ago whose demurrage receivable from the buyer is still being prepared: its 90-day time bar
 * is ten days away and documents are missing.
 *
 * The Ege Trader's voyage is recorded on the days it happened (see DemoClock): fixed, nominated, arrived, discharged
 * — her trips arriving as the carrier's spreadsheet — and completed eighty days ago, reconciled two days later.
 */
class DemoLaytimeSeeder extends Seeder
{
    public function run(TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $operations = User::query()->where('email', 'operations@atlas-commodities.test')->sole();
        $port = User::query()->where('email', 'port@atlas-commodities.test')->sole();
        $commercial = User::query()->where('email', 'commercial@atlas-commodities.test')->sole();

        $tenant->runForCompany($atlas, function () use ($operations, $port, $commercial): void {
            $aurora = Operation::query()->where('title', 'MV Aurora — steam coal Q3')->sole();
            app(SaveLaytimeCalculation::class)($commercial, $aurora, PortSide::Discharge);

            // The owners' agent logged the shift from the anchorage to the berth as waiting time; clause 6 of the
            // charter party says it does not count. One hour out, recalculated, the reason on the record.
            $eta = $aurora->eta_discharge ?? CarbonImmutable::now('UTC')->subDays(4);
            app(AddLaytimeOverride::class)($commercial, $aurora, PortSide::Discharge, LaytimeOverrideField::ExtraPeriod, [
                'from' => $eta->addHours(19)->toIso8601ZuluString(), 'to' => $eta->addHours(20)->toIso8601ZuluString(),
                'effect' => LaytimeEffect::Excluded->value, 'label' => 'Shifting anchorage to berth (CP clause 6)',
            ], 'Charter party clause 6: time shifting from anchorage to berth not to count. The agent logged the shift as waiting for berth.');
            app(SaveLaytimeCalculation::class)($commercial, $aurora, PortSide::Discharge);

            $levant = Operation::query()->where('title', 'MV Levant Star — steam coal')->sole();
            app(SaveLaytimeCalculation::class)($commercial, $levant, PortSide::Discharge);

            $this->egeTrader($operations, $port, $commercial);
        });
    }

    private function egeTrader(User $operations, User $port, User $commercial): void
    {
        $coal = Commodity::query()->where('name', 'Steam coal')->sole();
        $taranto = Port::query()->where('unlocode', 'ITTAR')->sole();
        $iskenderun = Port::query()->where('unlocode', 'TRISK')->sole();
        $buyer = Counterparty::query()->where('name', 'Iskenderun Steel Works')->sole();
        $supplier = Counterparty::query()->where('name', 'Mediterranean Coal Trading')->sole();
        $surveyor = Counterparty::query()->where('name', 'Levant Survey Services')->sole();
        $today = CarbonImmutable::now($iskenderun->timezone)->startOfDay();
        // Completion 80 local days ago, at 18:00 in Iskenderun.
        $completed = $today->subDays(80)->setTime(18, 0)->utc();
        $nor = $completed->subHours(76);
        $blAt = $nor->subDays(8)->setTime(15, 0);

        [$ege, $contract] = DemoClock::at($nor->subDays(40), function () use ($operations, $commercial, $coal, $taranto, $iskenderun, $buyer, $supplier, $nor): array {
            $ege = app(SaveOperation::class)($operations, new OperationData(
                commodity: $coal, loadPort: $taranto, dischargePort: $iskenderun, vessel: Vessel::query()->where('name', 'MV Ege Trader')->sole(),
                supplier: $supplier, buyer: $buyer, agent: Counterparty::query()->where('name', 'Hatay Port Agency')->sole(),
                blQuantityValue: '12000', blQuantityUnit: UnitOfMeasure::MetricTonne, blDate: $nor->subDays(8)->startOfDay(),
                laycanStart: $nor->subDays(11)->startOfDay(), laycanEnd: $nor->subDays(6)->startOfDay(),
                etaDischarge: $nor->subHours(2), title: 'MV Ege Trader — steam coal Q2',
            ));

            $contract = app(SaveContract::class)(new ContractData(
                type: ContractType::Sales, reference: 'ATL-ISC-2026-064', status: ContractStatus::Fulfilled, counterparty: $buyer, commodity: $coal,
                contractDate: $nor->subDays(40)->startOfDay(), incoterm: Incoterm::DAP, loadPort: $taranto, dischargePort: $iskenderun,
                laycanStart: $nor->subDays(11)->startOfDay(), laycanEnd: $nor->subDays(6)->startOfDay(),
                notes: 'Delivered at the steel works stockyard, seller trucks from the port. Laytime 48 hours SHINC, demurrage 14,000 USD per day pro rata, claims within 90 days of completion.',
                quantity: '12000', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '10',
                priceBasis: PriceBasis::Fixed, unitPrice: '136.5000', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
                dischargeRate: '6000', dischargeRateUnit: UnitOfMeasure::MetricTonne, laytimeBasis: LaytimeBasis::Shinc, noticeTimeHours: 12,
                demurrageRatePerDay: '14000', despatchRatePerDay: '7000', demurrageCurrency: 'USD', claimTimeBarDays: 90,
            ));
            $purchase = app(SaveContract::class)(new ContractData(
                type: ContractType::Purchase, reference: 'MCT-ATL-2026-022', status: ContractStatus::Fulfilled, counterparty: $supplier, commodity: $coal,
                contractDate: $nor->subDays(45)->startOfDay(), incoterm: Incoterm::FOB, loadPort: $taranto,
                laycanStart: $nor->subDays(11)->startOfDay(), laycanEnd: $nor->subDays(6)->startOfDay(),
                notes: 'Spot purchase, fixed price. Payment 30 days from bill of lading.',
                quantity: '12000', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '10',
                priceBasis: PriceBasis::Fixed, unitPrice: '94.5000', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
            ));
            foreach ([$contract, $purchase] as $signed) {
                app(LinkContractToOperation::class)->link($commercial, $signed, $ege);
                DemoDocuments::forContract($commercial, $signed);
            }
            app(TransitionOperation::class)($operations, $ege, OperationStatus::Planned);
            app(TransitionOperation::class)($operations, $ege, OperationStatus::Nominated);

            return [$ege, $contract];
        });

        DemoClock::at($blAt->addHours(2), function () use ($operations, $ege, $surveyor, $blAt): void {
            $survey = DemoDocuments::store($operations, $ege, DocumentType::DraftSurveyReport, 'lss-tar-2140-draft-survey.pdf', 'Load port draft survey LSS-TAR-2140',
                DemoQuantitiesSeeder::surveyReport('MV Ege Trader', 'Taranto', 'LSS-TAR-2140', '12,036.200', '8.90', $blAt->subHours(3)));
            $papers = DemoDocuments::store($operations, $ege, DocumentType::BillOfLading, 'bl-tar-isk-0688.pdf', 'Bill of lading TAR/ISK/0688',
                DemoQuantitiesSeeder::billOfLading('MV Ege Trader', 'TAR/ISK/0688', '12,000', $blAt));
            $record = app(RecordVesselFigure::class);
            $record($operations, $ege, new VesselFigureData(kind: VesselFigureKind::LoadDraftSurvey, quantity: '12036.200', unit: UnitOfMeasure::MetricTonne,
                measuredAt: $blAt->subHours(3), confidence: DataConfidence::Surveyor, moisturePct: '8.90', surveyor: $surveyor, sourceDocument: $survey, reference: 'LSS-TAR-2140'));
            $record($operations, $ege, new VesselFigureData(kind: VesselFigureKind::BillOfLading, quantity: '12000', unit: UnitOfMeasure::MetricTonne,
                measuredAt: $blAt, confidence: DataConfidence::Confirmed, moisturePct: '8.90', sourceDocument: $papers, reference: 'TAR/ISK/0688'));
        });

        $type = fn (string $code): SofEventType => SofEventType::query()->whereNull('company_id')->where('code', $code)->sole();
        $sof = [
            ['arrived_roads', $nor->subMinutes(30), null], ['nor_tendered', $nor, null], ['all_fast', $nor->addHours(9), null],
            ['commenced_cargo', $nor->addHours(11), null], ['weather_stoppage', $nor->addHours(30), $nor->addHours(38)],
            ['equipment_breakdown', $nor->addHours(50), $nor->addHours(53)], ['completed_cargo', $completed, null],
        ];
        DemoClock::at($nor->addHours(11), function () use ($operations, $ege): void {
            foreach ([OperationStatus::Arrived, OperationStatus::Berthed, OperationStatus::Discharging] as $status) {
                app(TransitionOperation::class)($operations, $ege, $status);
            }
        });

        // Six hours after completion: the agent's statement of facts, the outturn survey and the carrier's spreadsheet.
        DemoClock::at($completed->addHours(6), function () use ($operations, $port, $ege, $sof, $type, $surveyor, $nor, $completed): void {
            foreach ($sof as [$code, $at, $end]) {
                app(RecordSofEvent::class)($port, $ege, new SofEventData($type($code), PortSide::Discharge, $at, $end, DataConfidence::Confirmed));
            }
            DemoDocuments::store($port, $ege, DocumentType::StatementOfFacts, 'sof-ege-trader-iskenderun.pdf', 'Statement of facts MV Ege Trader, Iskenderun (signed)', [
                'Vessel: MV Ege Trader      Port: Iskenderun (all times local, Europe/Istanbul)', '',
                ...array_map(fn (array $e): string => sprintf('%s   %s%s', $e[1]->setTimezone('Europe/Istanbul')->format('d.m.Y H:i'), ucfirst(str_replace('_', ' ', $e[0])), $e[2] !== null ? ' until '.$e[2]->setTimezone('Europe/Istanbul')->format('d.m.Y H:i') : ''), $sof),
                '', 'Master                                Agent                                Receivers',
            ]);

            $this->egeTrips($operations, $ege, $nor->addHours(11), $completed, [[$nor->addHours(30), $nor->addHours(38)], [$nor->addHours(50), $nor->addHours(53)]]);

            $outturn = DemoDocuments::store($operations, $ege, DocumentType::DraftSurveyReport, 'lss-isk-3307-draft-survey.pdf', 'Discharge port draft survey LSS-ISK-3307',
                DemoQuantitiesSeeder::surveyReport('MV Ege Trader', 'Iskenderun', 'LSS-ISK-3307', '11,981.400', '9.30', $completed->addHours(1)));
            app(RecordVesselFigure::class)($operations, $ege, new VesselFigureData(kind: VesselFigureKind::DischargeDraftSurvey, quantity: '11981.400', unit: UnitOfMeasure::MetricTonne,
                measuredAt: $completed->addHours(1), confidence: DataConfidence::Surveyor, moisturePct: '9.30', surveyor: $surveyor, sourceDocument: $outturn, reference: 'LSS-ISK-3307'));

            app(TransitionOperation::class)($operations, $ege, OperationStatus::Completed);
        });

        DemoClock::at($completed->addDays(2), fn () => app(RunReconciliation::class)($operations, $ege));

        ['calculation' => $calculation] = app(SaveLaytimeCalculation::class)($commercial, $ege, PortSide::Discharge);
        $draft = app(CaseDraftFactory::class)->fromLaytime($calculation->load(['operation', 'contract.counterparty']));
        $case = app(OpenCase::class)($commercial, $ege, new CaseData(
            type: $draft->data->type, title: $draft->data->title, currency: $draft->data->currency, description: $draft->data->description,
            counterparty: $draft->data->counterparty, owner: $commercial, amountDetected: $draft->data->amountDetected,
            amountClaimed: $draft->data->amountClaimed, timeBarOn: $draft->data->timeBarOn, direction: $draft->data->direction,
        ), $draft->evidence, $calculation, $contract);
        app(TransitionCase::class)($commercial, $case, CaseStatus::EvidenceGathering);
        app(SyncDerivedCosts::class)(User::query()->where('email', 'finance@atlas-commodities.test')->sole(), $ege);
        DemoDocuments::store($commercial, $case, DocumentType::Correspondence, 'laytime-statement-ege-trader.pdf', 'Laytime statement MV Ege Trader (draft for the buyer)', [
            'Demurrage claim - MV Ege Trader, Iskenderun - contract ATL-ISC-2026-064',
            'Laytime allowed: 48 hours (12,000 t at 6,000 t per day, SHINC)',
            'Laytime commenced: on commencement of discharge, before notice time expired',
            'Excepted: weather stoppage 8 h 00 m, equipment breakdown (shore) 3 h 00 m',
            'Time used and demurrage: see the calculation attached to the case',
            '', 'Missing before submission: the NOR with the receivers\' acceptance and our demurrage invoice.',
        ]);
    }

    /**
     * The Ege Trader's 387 trucks, as Anadolu Lojistik's spreadsheet sent them after completion: one row a truck,
     * the cargo spread over the working time with no departures while the berth was stopped.
     *
     * @param  list<array{CarbonImmutable, CarbonImmutable}>  $stoppages
     */
    private function egeTrips(User $actor, Operation $ege, CarbonImmutable $from, CarbonImmutable $to, array $stoppages): void
    {
        mt_srand(64);
        $trucks = TransportAsset::query()->with('carrier')->where('kind', 'truck')->orderBy('id')->get();
        $drivers = Driver::query()->orderBy('id')->get();
        $rows = [];
        $target = 11_994_000;
        $loaded = 0;
        $at = $from->addMinutes(8);
        for ($i = 0; $loaded < $target; $i++) {
            foreach ($stoppages as [$stopFrom, $stopTo]) {
                if ($at->betweenIncluded($stopFrom, $stopTo)) {
                    $at = $stopTo->addMinutes(6);
                }
            }
            $net = min($target - $loaded, 30_200 + mt_rand(0, 2_200));
            $loaded += $net;
            /** @var TransportAsset $truck */
            $truck = $trucks[$i % $trucks->count()];
            /** @var Driver $driver */
            $driver = $drivers[$i % $drivers->count()];
            $tare = 13_900 + mt_rand(0, 800);
            $rows[] = DemoTripImport::row((string) $truck->display_identifier, (string) $truck->carrier?->name, $driver->full_name,
                sprintf('IRS-%06d', 420000 + $i), $at, $tare + $net, $tare, sprintf('ISK-P-%05d', 100 + $i), $at->addMinutes(80 + mt_rand(0, 40)), $net + mt_rand(-80, 30), sprintf('ISC-D-%05d', 700 + $i));
            $at = $at->addSeconds(intdiv($to->getTimestamp() - $from->getTimestamp() - 11 * 3600, 390));
        }

        $coordinator = User::query()->where('email', 'logistics@atlas-commodities.test')->sole();
        DemoTripImport::run($coordinator, $ege, 'anadolu-lojistik-ege-trader-seferler.csv', $rows);
    }
}
