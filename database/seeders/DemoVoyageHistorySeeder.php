<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Cases\Actions\AddCaseNote;
use App\Domain\Cases\Actions\OpenCase;
use App\Domain\Cases\Actions\RecordAgreement;
use App\Domain\Cases\Actions\RecordRecovery;
use App\Domain\Cases\Actions\TransitionCase;
use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Enums\CaseNoteKind;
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
use App\Domain\Finance\Actions\SaveCost;
use App\Domain\Finance\Actions\SyncDerivedCosts;
use App\Domain\Finance\DTOs\CostData;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\CostStatus;
use App\Domain\Invoicing\Actions\GenerateSalesInvoice;
use App\Domain\Invoicing\Actions\SaveInvoice;
use App\Domain\Invoicing\Actions\SaveInvoiceLine;
use App\Domain\Invoicing\Actions\TransitionInvoice;
use App\Domain\Invoicing\DTOs\InvoiceData;
use App\Domain\Invoicing\DTOs\InvoiceLineData;
use App\Domain\Invoicing\Enums\InvoiceDirection;
use App\Domain\Invoicing\Enums\InvoiceStage;
use App\Domain\Invoicing\Enums\InvoiceStatus;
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
use App\Domain\Reconciliation\Actions\RunReconciliation;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Sof\Actions\RecordSofEvent;
use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Enums\PortSide;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\Driver;
use App\Models\Invoice;
use App\Models\LaytimeCalculation;
use App\Models\Operation;
use App\Models\Port;
use App\Models\SofEventType;
use App\Models\TransportAsset;
use App\Models\User;
use App\Models\Vessel;
use App\Support\Tenancy\TenantContext;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Database\Seeders\Support\DemoClock;
use Database\Seeders\Support\DemoDocuments;
use Illuminate\Database\Seeder;

/**
 * A year of finished business behind the operations under way, so the twelve-month views, the vessel records and the
 * "detected → recovered" story have a history: four earlier voyages — fixed, discharged, reconciled, invoiced, paid —
 * and the books of the MV Ege Trader's last voyage, each recorded on the day it happened (DemoClock).
 *
 * One of them ran into demurrage that the buyer paid after a negotiation; the most recent one has a smaller
 * demurrage claim still being argued. Figures are fixed, not random, so the history reads the same every time.
 */
class DemoVoyageHistorySeeder extends Seeder
{
    /**
     * @var list<array{title: string, vessel: string, commodity: string, from: string, to: string, supplier: string, days_ago: int, bl: string,
     *     load_survey: string, outturn: string, moisture: string, buy: string, sell: string, freight: string, rate: string, demurrage: string,
     *     working_hours: int, refs: array{sales: string, purchase: string, bl: string, survey: string, outturn: string}, port_dues: string, stevedoring: string, stoppage: array{string, int, int}}>
     */
    private const array VOYAGES = [
        ['title' => 'MV Kilikya — steam coal Q4 2025', 'vessel' => 'MV Kilikya', 'commodity' => 'Steam coal', 'from' => 'ITTAR', 'to' => 'TRISK',
            'supplier' => 'Mediterranean Coal Trading', 'days_ago' => 300, 'bl' => '6000', 'load_survey' => '6018.400', 'outturn' => '5989.300', 'moisture' => '9.40',
            'buy' => '91.2000', 'sell' => '135.2500', 'freight' => '18.9000', 'rate' => '6000', 'demurrage' => '12000', 'working_hours' => 16,
            'refs' => ['sales' => 'ATL-ISC-2025-188', 'purchase' => 'MCT-ATL-2025-071', 'bl' => 'TAR/ISK/0402', 'survey' => 'LSS-TAR-1688', 'outturn' => 'LSS-ISK-2730'],
            'port_dues' => '688400.0000', 'stevedoring' => '15600.0000', 'stoppage' => ['weather_stoppage', 5, 2]],
        ['title' => 'MV Ege Trader — iron ore fines', 'vessel' => 'MV Ege Trader', 'commodity' => 'Iron ore fines', 'from' => 'ROCND', 'to' => 'TRISK',
            'supplier' => 'Danubia Minerals', 'days_ago' => 215, 'bl' => '5500', 'load_survey' => '5526.800', 'outturn' => '5497.100', 'moisture' => '8.10',
            'buy' => '84.6000', 'sell' => '122.2500', 'freight' => '14.5000', 'rate' => '5000', 'demurrage' => '11000', 'working_hours' => 22,
            'refs' => ['sales' => 'ATL-ISC-2026-019', 'purchase' => 'DNM-ATL-2026-004', 'bl' => 'CND/ISK/0117', 'survey' => 'LSS-CND-0381', 'outturn' => 'LSS-ISK-2914'],
            'port_dues' => '702900.0000', 'stevedoring' => '14850.0000', 'stoppage' => ['awaiting_trucks', 9, 3]],
        ['title' => 'MV Toros — steam coal Q2', 'vessel' => 'MV Toros', 'commodity' => 'Steam coal', 'from' => 'ITTAR', 'to' => 'TRISK',
            'supplier' => 'Mediterranean Coal Trading', 'days_ago' => 150, 'bl' => '6500', 'load_survey' => '6531.900', 'outturn' => '6488.700', 'moisture' => '9.00',
            'buy' => '93.4000', 'sell' => '127.9000', 'freight' => '18.2000', 'rate' => '6000', 'demurrage' => '15000', 'working_hours' => 46,
            'refs' => ['sales' => 'ATL-ISC-2026-041', 'purchase' => 'MCT-ATL-2026-012', 'bl' => 'TAR/ISK/0519', 'survey' => 'LSS-TAR-1902', 'outturn' => 'LSS-ISK-3018'],
            'port_dues' => '829500.0000', 'stevedoring' => '17550.0000', 'stoppage' => ['equipment_breakdown', 20, 4]],
        ['title' => 'MV Ege Trader — steam coal Q3', 'vessel' => 'MV Ege Trader', 'commodity' => 'Steam coal', 'from' => 'ITTAR', 'to' => 'TRISK',
            'supplier' => 'Mediterranean Coal Trading', 'days_ago' => 33, 'bl' => '5000', 'load_survey' => '5017.600', 'outturn' => '4994.800', 'moisture' => '9.20',
            'buy' => '95.1000', 'sell' => '138.7500', 'freight' => '19.4000', 'rate' => '6000', 'demurrage' => '14000', 'working_hours' => 24,
            'refs' => ['sales' => 'ATL-ISC-2026-097', 'purchase' => 'MCT-ATL-2026-029', 'bl' => 'TAR/ISK/0831', 'survey' => 'LSS-TAR-2236', 'outturn' => 'LSS-ISK-3312'],
            'port_dues' => '780300.0000', 'stevedoring' => '13500.0000', 'stoppage' => ['weather_stoppage', 11, 3]],
    ];

    public function run(TenantContext $tenant): void
    {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();

        $tenant->runForCompany($atlas, function () use ($atlas): void {
            $today = CarbonImmutable::now($atlas->default_timezone)->startOfDay();

            foreach (self::VOYAGES as $voyage) {
                // The MV Ege Trader's books slot in between, in the order the invoices were issued.
                if ($voyage['days_ago'] < 80) {
                    $this->egeTraderBooks();
                }
                $this->voyage($voyage, $today->subDays($voyage['days_ago'])->setTime(16, 0)->utc());
            }
        });
    }

    /**
     * @param  array{title: string, vessel: string, commodity: string, from: string, to: string, supplier: string, days_ago: int, bl: string,
     *     load_survey: string, outturn: string, moisture: string, buy: string, sell: string, freight: string, rate: string, demurrage: string,
     *     working_hours: int, refs: array{sales: string, purchase: string, bl: string, survey: string, outturn: string}, port_dues: string, stevedoring: string, stoppage: array{string, int, int}}  $v
     */
    private function voyage(array $v, CarbonImmutable $completed): void
    {
        $operations = $this->user('operations');
        $commercial = $this->user('commercial');
        $port = $this->user('port');
        $field = $this->user('field');
        $commodity = Commodity::query()->where('name', $v['commodity'])->sole();
        $loadPort = Port::query()->where('unlocode', $v['from'])->sole();
        $dischargePort = Port::query()->where('unlocode', $v['to'])->sole();
        $buyer = $this->party('Iskenderun Steel Works');
        $supplier = $this->party($v['supplier']);
        $commenced = $completed->subHours($v['working_hours']);
        $nor = $commenced->subHours(8);
        $blAt = $nor->subDays(5)->setTime(11, 0);

        // Fixed about three weeks before she arrived.
        [$operation, $sales] = DemoClock::at($nor->subDays(25), function () use ($v, $operations, $commercial, $commodity, $loadPort, $dischargePort, $buyer, $supplier, $nor): array {
            $operation = app(SaveOperation::class)($operations, new OperationData(
                commodity: $commodity, loadPort: $loadPort, dischargePort: $dischargePort, vessel: Vessel::query()->where('name', $v['vessel'])->sole(),
                supplier: $supplier, buyer: $buyer, agent: $this->party('Hatay Port Agency'),
                blQuantityValue: $v['bl'], blQuantityUnit: UnitOfMeasure::MetricTonne, blDate: $nor->subDays(5)->startOfDay(),
                laycanStart: $nor->subDays(8)->startOfDay(), laycanEnd: $nor->subDays(4)->startOfDay(), etaDischarge: $nor->subHour(), title: $v['title'],
            ));
            $sales = app(SaveContract::class)(new ContractData(
                type: ContractType::Sales, reference: $v['refs']['sales'], status: ContractStatus::Fulfilled, counterparty: $buyer, commodity: $commodity,
                contractDate: $nor->subDays(30)->startOfDay(), incoterm: Incoterm::DAP, loadPort: $loadPort, dischargePort: $dischargePort,
                laycanStart: $nor->subDays(8)->startOfDay(), laycanEnd: $nor->subDays(4)->startOfDay(),
                notes: $v['days_ago'] === 150
                    ? 'Sold forward in January at a fixed price, delivered to the steel works stockyard; the cargo was bought later, after the market had moved up. Outturn weight governs, laytime at the discharge rate SHINC, claims within 90 days of completion.'
                    : 'Delivered at the steel works stockyard: the seller ships, discharges and trucks from the port. Outturn weight governs. Laytime at the discharge rate SHINC, claims within 90 days of completion.',
                quantity: $v['bl'], quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '10',
                priceBasis: PriceBasis::Fixed, unitPrice: $v['sell'], priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
                dischargeRate: $v['rate'], dischargeRateUnit: UnitOfMeasure::MetricTonne, laytimeBasis: LaytimeBasis::Shinc, noticeTimeHours: 6,
                demurrageRatePerDay: $v['demurrage'], despatchRatePerDay: (string) intdiv((int) $v['demurrage'], 2), demurrageCurrency: 'USD', claimTimeBarDays: 90,
            ));
            $purchase = app(SaveContract::class)(new ContractData(
                type: ContractType::Purchase, reference: $v['refs']['purchase'], status: ContractStatus::Fulfilled, counterparty: $supplier, commodity: $commodity,
                contractDate: $nor->subDays(33)->startOfDay(), incoterm: Incoterm::FOB, loadPort: $loadPort,
                laycanStart: $nor->subDays(8)->startOfDay(), laycanEnd: $nor->subDays(4)->startOfDay(),
                notes: 'Spot purchase, fixed price. Payment 30 days from bill of lading.',
                quantity: $v['bl'], quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '10',
                priceBasis: PriceBasis::Fixed, unitPrice: $v['buy'], priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne,
            ));
            foreach ([$sales, $purchase] as $contract) {
                app(LinkContractToOperation::class)->link($commercial, $contract, $operation);
                DemoDocuments::forContract($commercial, $contract);
            }
            app(TransitionOperation::class)($operations, $operation, OperationStatus::Planned);
            app(TransitionOperation::class)($operations, $operation, OperationStatus::Nominated);

            return [$operation, $sales];
        });

        $surveyor = $this->party('Levant Survey Services');
        DemoClock::at($blAt->addHours(3), function () use ($v, $operations, $operation, $surveyor, $blAt, $loadPort): void {
            $survey = DemoDocuments::store($operations, $operation, DocumentType::DraftSurveyReport, strtolower($v['refs']['survey']).'.pdf', 'Load port draft survey '.$v['refs']['survey'],
                DemoQuantitiesSeeder::surveyReport($v['vessel'], $loadPort->name, $v['refs']['survey'], number_format((float) $v['load_survey'], 3), $v['moisture'], $blAt->subHours(3)));
            $papers = DemoDocuments::store($operations, $operation, DocumentType::BillOfLading, 'bl-'.strtolower(str_replace('/', '-', $v['refs']['bl'])).'.pdf', 'Bill of lading '.$v['refs']['bl'],
                DemoQuantitiesSeeder::billOfLading($v['vessel'], $v['refs']['bl'], number_format((int) $v['bl']), $blAt, $loadPort->name, 'Iskenderun, Türkiye', $v['commodity'].' in bulk'));
            app(RecordVesselFigure::class)($operations, $operation, new VesselFigureData(kind: VesselFigureKind::LoadDraftSurvey, quantity: $v['load_survey'], unit: UnitOfMeasure::MetricTonne,
                measuredAt: $blAt->subHours(3), confidence: DataConfidence::Surveyor, moisturePct: $v['moisture'], surveyor: $surveyor, sourceDocument: $survey, reference: $v['refs']['survey']));
            app(RecordVesselFigure::class)($operations, $operation, new VesselFigureData(kind: VesselFigureKind::BillOfLading, quantity: $v['bl'], unit: UnitOfMeasure::MetricTonne,
                measuredAt: $blAt, confidence: DataConfidence::Confirmed, moisturePct: $v['moisture'], sourceDocument: $papers, reference: $v['refs']['bl']));
        });

        DemoClock::at($commenced, function () use ($operations, $operation): void {
            foreach ([OperationStatus::Arrived, OperationStatus::Berthed, OperationStatus::Discharging] as $status) {
                app(TransitionOperation::class)($operations, $operation, $status);
            }
        });

        DemoClock::at($completed->addHours(6), function () use ($v, $operations, $port, $field, $operation, $surveyor, $nor, $commenced, $completed): void {
            $type = fn (string $code): SofEventType => SofEventType::query()->whereNull('company_id')->where('code', $code)->sole();
            foreach ([
                ['arrived_roads', $nor->subMinutes(30)], ['nor_tendered', $nor], ['all_fast', $nor->addHours(6)],
                ['commenced_cargo', $commenced], ['completed_cargo', $completed],
            ] as [$code, $at]) {
                app(RecordSofEvent::class)($port, $operation, new SofEventData($type($code), PortSide::Discharge, $at, null, DataConfidence::Confirmed));
            }
            [$stoppage, $after, $hours] = $v['stoppage'];
            app(RecordSofEvent::class)($port, $operation, new SofEventData($type($stoppage), PortSide::Discharge, $commenced->addHours($after), $commenced->addHours($after + $hours), DataConfidence::Confirmed));

            $this->trips($field, $operation, $commenced, $completed, (int) round((float) $v['outturn'] * 1000 * 1.0006), $v['days_ago']);

            $outturn = DemoDocuments::store($operations, $operation, DocumentType::DraftSurveyReport, strtolower($v['refs']['outturn']).'.pdf', 'Discharge port draft survey '.$v['refs']['outturn'],
                DemoQuantitiesSeeder::surveyReport($v['vessel'], 'Iskenderun', $v['refs']['outturn'], number_format((float) $v['outturn'], 3), $v['moisture'], $completed->addHour()));
            app(RecordVesselFigure::class)($operations, $operation, new VesselFigureData(kind: VesselFigureKind::DischargeDraftSurvey, quantity: $v['outturn'], unit: UnitOfMeasure::MetricTonne,
                measuredAt: $completed->addHour(), confidence: DataConfidence::Surveyor, moisturePct: $v['moisture'], surveyor: $surveyor, sourceDocument: $outturn, reference: $v['refs']['outturn']));

            app(TransitionOperation::class)($operations, $operation, OperationStatus::Completed);
        });

        $calculation = DemoClock::at($completed->addDays(2), function () use ($operations, $commercial, $operation) {
            app(RunReconciliation::class)($operations, $operation);

            return app(SaveLaytimeCalculation::class)($commercial, $operation, PortSide::Discharge)['calculation'];
        });

        $this->books($operation, $v, $blAt, $completed, $sales);

        // Demurrage the buyer owes is claimed; the Toros claim was argued down and paid, the latest is still open.
        if ($calculation->demurrage()?->amount->isPositive() === true) {
            $this->demurrageClaim($operation, $calculation, $sales, $completed, settled: $v['days_ago'] > 90);
        }
    }

    /**
     * Freight, port and survey costs, the supplier's invoice paid 30 days after the bill of lading and the final sales
     * invoice on the outturn survey, paid 30 days after issue — each on its own date.
     *
     * @param  array{title: string, vessel: string, commodity: string, from: string, to: string, supplier: string, days_ago: int, bl: string,
     *     load_survey: string, outturn: string, moisture: string, buy: string, sell: string, freight: string, rate: string, demurrage: string,
     *     working_hours: int, refs: array{sales: string, purchase: string, bl: string, survey: string, outturn: string}, port_dues: string, stevedoring: string, stoppage: array{string, int, int}}  $v
     */
    private function books(Operation $operation, array $v, CarbonImmutable $blAt, CarbonImmutable $completed, Contract $sales): void
    {
        $finance = $this->user('finance');
        $tonnes = Quantity::of($v['bl'], UnitOfMeasure::MetricTonne);
        $freight = (string) BigDecimal::of($v['bl'])->multipliedBy($v['freight'])->toScale(4);
        $cargo = (string) BigDecimal::of($v['bl'])->multipliedBy($v['buy'])->toScale(4);
        $purchase = Contract::query()->where('reference', $v['refs']['purchase'])->sole();

        $supplierInvoice = DemoClock::at($blAt->addDay(), function () use ($finance, $operation, $v, $tonnes, $freight, $cargo, $purchase, $blAt): Invoice {
            app(SaveCost::class)($finance, $operation, new CostData(
                category: CostCategory::Freight, status: CostStatus::Settled, description: sprintf('Voyage freight, %s t at %s USD/t', number_format((int) $v['bl']), rtrim(rtrim($v['freight'], '0'), '.')),
                amount: $freight, currency: 'USD', incurredOn: $blAt->startOfDay(), counterparty: $this->party('Marmara Bulk Carriers'),
                quantity: $tonnes, unitRate: $v['freight'], unit: UnitOfMeasure::MetricTonne->value,
            ));

            $invoice = app(SaveInvoice::class)($finance, $operation, new InvoiceData(
                direction: InvoiceDirection::Payable, stage: InvoiceStage::Final, counterparty: $purchase->counterparty,
                number: $v['refs']['purchase'].'/INV', issueDate: $blAt->startOfDay(), currency: 'USD', dueDate: $blAt->addDays(30)->startOfDay(), contract: $purchase,
            ));
            app(SaveInvoiceLine::class)($invoice, new InvoiceLineData(category: CostCategory::Cargo, description: sprintf('%s, %s t at %s USD/t', $v['commodity'], number_format((int) $v['bl']), rtrim(rtrim($v['buy'], '0'), '.')),
                amount: $cargo, quantity: $tonnes, unit: UnitOfMeasure::MetricTonne->value, unitPrice: $v['buy']));
            app(TransitionInvoice::class)($finance, $invoice, InvoiceStatus::Received);
            app(TransitionInvoice::class)($finance, $invoice, InvoiceStatus::Approved);

            return $invoice;
        });

        $salesInvoice = DemoClock::at($completed->addDays(4), function () use ($finance, $operation, $v, $completed, $sales): Invoice {
            foreach ([
                [CostCategory::PortCharges, 'Port dues, pilotage and towage Iskenderun', $v['port_dues'], 'TRY', 'Hatay Port Agency'],
                [CostCategory::Stevedoring, 'Discharge gangs', $v['stevedoring'], 'USD', 'Körfez Stevedoring'],
                [CostCategory::Survey, 'Draft surveys at both ends', '3600.0000', 'USD', 'Levant Survey Services'],
                [CostCategory::Agency, 'Agency fee', '2250.0000', 'USD', 'Hatay Port Agency'],
                // Sold delivered at the stockyard: the cargo is at our risk until it is there, 0.07 % on 110 % of its value.
                [CostCategory::Insurance, 'Cargo insurance to the steel works, ICC (A)', (string) BigDecimal::of($v['bl'])->multipliedBy($v['sell'])->multipliedBy('0.00077')->toScale(0, RoundingMode::HalfUp)->toScale(4), 'USD', 'Ege Freight Brokers'],
            ] as [$category, $description, $amount, $currency, $counterparty]) {
                app(SaveCost::class)($finance, $operation, new CostData(category: $category, status: CostStatus::Settled, description: $description,
                    amount: $amount, currency: $currency, incurredOn: $completed->startOfDay(), counterparty: $this->party($counterparty)));
            }
            app(SyncDerivedCosts::class)($finance, $operation);

            $invoice = app(GenerateSalesInvoice::class)($finance, $operation, $sales, InvoiceStage::Final)['invoice'];
            app(TransitionInvoice::class)($finance, $invoice, InvoiceStatus::Issued);

            return $invoice;
        });

        $now = CarbonImmutable::now('UTC');
        foreach ([[$supplierInvoice, $blAt->addDays(30)], [$salesInvoice, $completed->addDays(34)]] as [$invoice, $paidOn]) {
            if ($paidOn->lessThan($now)) {
                DemoClock::at($paidOn, fn () => app(TransitionInvoice::class)($finance, $invoice, InvoiceStatus::Paid));
            }
        }
    }

    /**
     * The demurrage receivable from the buyer: opened from the laytime calculation a few days after completion and
     * submitted with the statement of facts. An old one was argued down and paid; a recent one is still being argued.
     */
    private function demurrageClaim(Operation $operation, LaytimeCalculation $calculation, Contract $sales, CarbonImmutable $completed, bool $settled): void
    {
        $commercial = $this->user('commercial');

        DemoClock::at($completed->addDays(6), function () use ($commercial, $operation, $calculation, $sales, $completed, $settled): void {
            $draft = app(CaseDraftFactory::class)->fromLaytime($calculation->load(['operation', 'contract.counterparty']));
            $case = app(OpenCase::class)($commercial, $operation, new CaseData(
                type: $draft->data->type, title: $draft->data->title, currency: $draft->data->currency, description: $draft->data->description,
                counterparty: $draft->data->counterparty, owner: $commercial, amountDetected: $draft->data->amountDetected,
                amountClaimed: $draft->data->amountClaimed, timeBarOn: $draft->data->timeBarOn, direction: $draft->data->direction,
            ), $draft->evidence, $calculation, $sales);
            // The claim pack the checklist asks for: the signed SOF, the NOR and our demurrage invoice.
            DemoDocuments::store($commercial, $case, DocumentType::StatementOfFacts, 'sof-'.$operation->reference.'-signed.pdf', 'Statement of facts '.$operation->title.' (master-signed)', [
                'Vessel: '.($operation->vessel !== null ? $operation->vessel->name : $operation->title).'      Port: Iskenderun (local time)', '',
                'Arrived, NOR tendered, berthed, commenced and completed as per the attached laytime statement.', '', 'Master                                Agent                                Receivers',
            ]);
            DemoDocuments::store($commercial, $case, DocumentType::NoticeOfReadiness, 'nor-'.$operation->reference.'.pdf', 'Notice of readiness '.$operation->title, [
                'Notice of readiness tendered on arrival at Iskenderun and accepted by receivers, subject to the terms of the contract.', '', 'Master',
            ]);
            DemoDocuments::store($commercial, $case, DocumentType::Invoice, 'demurrage-invoice-'.$operation->reference.'.pdf', 'Demurrage invoice '.$operation->reference, [
                'Atlas Commodities - demurrage invoice', 'Contract '.$sales->reference.', '.$operation->title,
                'Amount: '.$case->currency.' '.number_format((float) ($case->amount_claimed ?? $case->amount_detected ?? 0), 2), 'Payable within 30 days.',
            ]);
            DemoDocuments::store($commercial, $case, DocumentType::Correspondence, 'demurrage-claim-'.$case->reference.'.pdf', 'Demurrage claim letter '.$case->reference, [
                'To: Iskenderun Steel Works, raw materials department',
                'Re: '.$operation->title.' - demurrage under contract '.$sales->reference,
                '',
                'Please find enclosed our laytime statement, the master-signed statement of facts and the notice of readiness.',
                'Demurrage is claimed as calculated in the enclosed statement, payable within 30 days.',
                '', 'Atlas Commodities, commercial department',
            ]);
            app(TransitionCase::class)($commercial, $case, CaseStatus::Submitted);
            $claimed = (string) ($case->amount_claimed ?? $case->amount_detected ?? '0');

            if (! $settled) {
                app(AddCaseNote::class)($commercial, $case, CaseNoteKind::Correspondence, 'Claim with laytime statement, SOF and NOR sent to the buyer.', $completed->addDays(6), 'out', 'ATL-DEM-'.$operation->reference);
                app(TransitionCase::class)($commercial, $case, CaseStatus::Negotiating);
                // Finance refreshes the derived lines: the open claim now stands in for the raw calculation.
                app(SyncDerivedCosts::class)($this->user('finance'), $operation);

                return;
            }

            $agreed = (string) BigDecimal::of($claimed)->multipliedBy('0.85')->toScale(2, RoundingMode::Down);
            DemoClock::at($completed->addDays(41), function () use ($commercial, $case, $agreed, $completed): void {
                app(AddCaseNote::class)($commercial, $case, CaseNoteKind::Correspondence, 'Buyer disputes the first six hours after NOR (berth congestion at the steel works jetty). Settlement offered at 85 %.', $completed->addDays(39), 'in', 'ISC/RM/2026/'.$case->id);
                app(TransitionCase::class)($commercial, $case, CaseStatus::Negotiating);
                app(RecordAgreement::class)($commercial, $case, $agreed, $completed->addDays(41), 'Accepted 85 % in full and final settlement.');
            });
            DemoClock::at($completed->addDays(58), function () use ($commercial, $case, $agreed, $completed): void {
                app(RecordRecovery::class)($commercial, $case, $agreed, $completed->addDays(58), 'ISC-PAY-'.$case->id, 'Paid by the buyer with the next cargo invoice.');
                if (! $case->refresh()->status->isClosed()) {
                    app(TransitionCase::class)($commercial, $case, CaseStatus::Recovered);
                }
                app(SyncDerivedCosts::class)($this->user('finance'), $case->operation);
            });
        });
    }

    /**
     * The MV Ege Trader's last voyage (DemoLaytimeSeeder) in the books: freight and cargo when she loaded, port costs and
     * the final sales invoice after completion, both invoices paid since.
     */
    private function egeTraderBooks(): void
    {
        $ege = Operation::query()->where('title', 'MV Ege Trader — steam coal Q2')->sole();
        $sales = Contract::query()->where('reference', 'ATL-ISC-2026-064')->sole();
        $completed = CarbonImmutable::now('Europe/Istanbul')->startOfDay()->subDays(80)->setTime(18, 0)->utc();
        $blAt = $completed->subHours(76)->subDays(8)->setTime(15, 0);

        $this->books($ege, [
            'title' => $ege->title ?? 'MV Ege Trader', 'vessel' => 'MV Ege Trader', 'commodity' => 'Steam coal', 'from' => 'ITTAR', 'to' => 'TRISK',
            'supplier' => 'Mediterranean Coal Trading', 'days_ago' => 80, 'bl' => '12000', 'load_survey' => '12036.200', 'outturn' => '11981.400', 'moisture' => '8.90',
            'buy' => '94.5000', 'sell' => '136.5000', 'freight' => '19.1000', 'rate' => '6000', 'demurrage' => '14000', 'working_hours' => 65,
            'refs' => ['sales' => 'ATL-ISC-2026-064', 'purchase' => 'MCT-ATL-2026-022', 'bl' => 'TAR/ISK/0688', 'survey' => 'LSS-TAR-2140', 'outturn' => 'LSS-ISK-3307'],
            'port_dues' => '1152300.0000', 'stevedoring' => '26400.0000', 'stoppage' => ['weather_stoppage', 19, 8],
        ], $blAt, $completed, $sales);
    }

    /**
     * Trucks spread evenly over the working time, a little lost on the road, nothing an exception would flag.
     */
    private function trips(User $field, Operation $operation, CarbonImmutable $from, CarbonImmutable $to, int $kilograms, int $seed): void
    {
        mt_srand($seed);
        $trucks = TransportAsset::query()->with('carrier')->where('kind', 'truck')->orderBy('id')->get();
        $drivers = Driver::query()->orderBy('id')->get();
        $count = (int) ceil($kilograms / 31_300);
        $step = max(60, intdiv($to->getTimestamp() - $from->getTimestamp(), $count));
        $loaded = 0;

        for ($i = 0; $loaded < $kilograms; $i++) {
            $net = min($kilograms - $loaded, 30_200 + mt_rand(0, 2_200));
            $loaded += $net;
            /** @var TransportAsset $truck */
            $truck = $trucks[$i % $trucks->count()];
            $tare = 13_900 + mt_rand(0, 800);
            $departed = $from->addSeconds($i * $step + mt_rand(0, 120));
            $leg = app(RecordTruckLoad::class)($field, $operation, new TruckLoadData(
                vehicle: (string) $truck->display_identifier,
                reading: WeighbridgeReading::from((string) ($tare + $net), (string) $tare, null, UnitOfMeasure::Kilogram),
                measuredAt: $departed,
                carrier: $truck->carrier,
                driver: $drivers[$i % $drivers->count()],
                ticketNumber: sprintf('ISK-H%d-%04d', $seed, $i + 1),
                destination: 'Iskenderun Steel Works stockyard',
            ));
            app(RecordTruckArrival::class)($field, $leg, new TruckArrivalData(
                reading: WeighbridgeReading::from((string) ($tare + $net - mt_rand(0, 70)), (string) $tare, null, UnitOfMeasure::Kilogram),
                measuredAt: $departed->addMinutes(80 + mt_rand(0, 40)),
                ticketNumber: sprintf('ISC-H%d-%04d', $seed, $i + 1),
            ));
        }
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
