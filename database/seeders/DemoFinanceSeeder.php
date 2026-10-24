<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Finance\Actions\SaveCost;
use App\Domain\Finance\Actions\SyncDerivedCosts;
use App\Domain\Finance\DTOs\CostData;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\CostSource;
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
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Cost;
use App\Models\Counterparty;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;

/**
 * The money side of the operations under way: the sales invoice we issued for MV Aurora's cargo and a haulage
 * invoice that bills 6.4 % above the tariff — so the "expected vs billed" check, the overbilling exception and the
 * case it can open are all visible at once — the MV Levant Star's first bookings, the split cargo invoiced on its
 * outturn, and the wheat cargo's estimates. (Rates and tariffs: DemoFinanceReferenceSeeder; finished voyages:
 * DemoVoyageHistorySeeder.)
 */
class DemoFinanceSeeder extends Seeder
{
    public function run(
        TenantContext $tenant,
        SaveCost $saveCost,
        SyncDerivedCosts $sync,
        GenerateSalesInvoice $generate,
        SaveInvoice $saveInvoice,
        SaveInvoiceLine $saveLine,
        TransitionInvoice $transition,
    ): void {
        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $finance = User::query()->where('email', 'finance@atlas-commodities.test')->first()
            ?? User::query()->where('email', 'owner@atlas-commodities.test')->sole();

        $tenant->runForCompany($atlas, function () use ($atlas, $finance, $saveCost, $sync, $generate, $saveInvoice, $saveLine, $transition): void {
            $today = CarbonImmutable::parse(CarbonImmutable::now($atlas->default_timezone)->toDateString(), 'UTC');
            $party = fn (string $name): Counterparty => Counterparty::query()->where('name', $name)->sole();

            // Rates and carrier tariffs are already in place (DemoFinanceReferenceSeeder).
            $anadolu = $party('Anadolu Lojistik');
            $hatay = $party('Hatay Nakliyat');

            $aurora = Operation::query()->where('title', 'MV Aurora — steam coal Q3')->sole();
            $purchase = Contract::query()->where('reference', 'MCT-ATL-2026-031')->first();

            // Port side costs we already know about, in the currency they were invoiced in.
            foreach ([
                [CostCategory::PortCharges, CostStatus::Confirmed, 'Port dues and pilotage Iskenderun', '1874500.0000', 'TRY', 'Hatay Port Agency', 2],
                [CostCategory::Stevedoring, CostStatus::Confirmed, 'Discharge gang, 4 shifts', '38400.0000', 'USD', 'Körfez Stevedoring', 1],
                [CostCategory::Survey, CostStatus::Estimated, 'Draft survey at both ends', '4200.0000', 'USD', 'Levant Survey Services', 3],
                [CostCategory::Agency, CostStatus::Confirmed, 'Agency fee', '2750.0000', 'USD', 'Hatay Port Agency', 2],
            ] as [$category, $status, $description, $amount, $currency, $counterparty, $daysBack]) {
                $saveCost($finance, $aurora, new CostData(
                    category: $category, status: $status, description: $description, amount: $amount, currency: $currency,
                    incurredOn: $today->subDays($daysBack), counterparty: $party($counterparty),
                ));
            }

            // The charter freight, agreed in the voyage charter party.
            $charter = Contract::query()->where('reference', 'CP-AURORA-2026-07')->first();
            $saveCost($finance, $aurora, new CostData(
                category: CostCategory::Freight, status: CostStatus::Confirmed,
                description: 'Voyage charter freight, 18,500 t at 18.50 USD/t', amount: '342250.0000', currency: 'USD',
                incurredOn: $today->subDays(6), counterparty: $party('Aurora Maritime'), contract: $charter,
                quantity: Quantity::of('18500', UnitOfMeasure::MetricTonne), unitRate: '18.5000', unit: UnitOfMeasure::MetricTonne->value,
            ));

            // The cargo itself. The purchase contract is formula priced, so the settled amount arrives as an invoice
            // rather than being derived — and once approved it is the cost of goods in the P&L.
            $cargo = $saveInvoice($finance, $aurora, new InvoiceData(
                direction: InvoiceDirection::Payable, stage: InvoiceStage::Provisional, counterparty: $party('Mediterranean Coal Trading'),
                number: 'MCT-2026-2210', issueDate: $today->subDays(9), currency: 'USD', dueDate: $today->addDays(21), contract: $purchase,
            ));
            $saveLine($cargo, new InvoiceLineData(
                category: CostCategory::Cargo, description: 'Steam coal 18,500 t at 96.00 USD/t (API2 August average less 2.50)',
                amount: '1776000.0000', quantity: Quantity::of('18500', UnitOfMeasure::MetricTonne),
                unit: UnitOfMeasure::MetricTonne->value, unitPrice: '96.0000',
            ));
            $transition($finance, $cargo, InvoiceStatus::Received);
            $transition($finance, $cargo, InvoiceStatus::Approved);

            // The sales invoice for the cargo: provisional, on the bill of lading figure.
            $sales = Contract::query()->where('reference', 'ATL-ISC-2026-112')->first();
            if ($sales !== null) {
                $transition($finance, $generate($finance, $aurora, $sales, InvoiceStage::Provisional)['invoice'], InvoiceStatus::Issued);
            }

            // Derived lines first: the tariff says what this carrier's haulage should cost.
            $sync($finance, $aurora);
            $expected = Cost::query()->where('operation_id', $aurora->id)->where('category', CostCategory::InlandTransport)
                ->where('source', CostSource::CarrierRate)->where('counterparty_id', $anadolu->id)->sole();

            // The haulage invoice bills 6.4 % above that tariff — over tolerance, so it waits for a decision.
            $billed = $expected->money()->amount->multipliedBy('1.064')->toScale(2, RoundingMode::HalfUp);
            $haulage = $saveInvoice($finance, $aurora, new InvoiceData(
                direction: InvoiceDirection::Payable, stage: InvoiceStage::Final, counterparty: $anadolu, number: 'AL-2026-1184',
                issueDate: $today->subDays(2), currency: 'USD', dueDate: $today->addDays(28),
                notes: 'Received by e-mail from the dispatch desk.',
            ));
            $saveLine($haulage, new InvoiceLineData(category: CostCategory::InlandTransport, description: 'Coal haulage Iskenderun port → steel works', amount: (string) $billed));
            $saveLine($haulage, new InvoiceLineData(category: CostCategory::Other, description: 'Waiting time at the gate, 11 h', amount: '1650.0000', sortOrder: 200));
            $transition($finance, $haulage, InvoiceStatus::Received);

            // Hatay Nakliyat invoiced exactly what its tariff implies and has been approved and paid.
            $hatayExpected = Cost::query()->where('operation_id', $aurora->id)->where('category', CostCategory::InlandTransport)
                ->where('source', CostSource::CarrierRate)->where('counterparty_id', $hatay->id)->first();
            if ($hatayExpected !== null) {
                $settled = $saveInvoice($finance, $aurora, new InvoiceData(
                    direction: InvoiceDirection::Payable, stage: InvoiceStage::Final, counterparty: $hatay, number: 'HN-2026-0442',
                    issueDate: $today->subDays(5), currency: 'USD', dueDate: $today->addDays(25),
                ));
                $saveLine($settled, new InvoiceLineData(category: CostCategory::InlandTransport, description: 'Coal haulage, spot agreement', amount: $hatayExpected->amount));
                $transition($finance, $settled, InvoiceStatus::Received);
                $transition($finance, $settled, InvoiceStatus::Approved);
                $transition($finance, $settled, InvoiceStatus::Paid);
            }

            $sync($finance, $aurora);

            $this->levantStar($finance, $party, $today);
            $this->splitCargo($finance, $party, $today);
            $this->wheat($finance, $party, $today);
        });
    }

    /**
     * Freight on the bill of lading, the port's first estimates, the supplier's provisional invoice (approved, so the
     * cargo is in the result) and our provisional sales invoice on the bill of lading.
     *
     * @param  callable(string): Counterparty  $party
     */
    private function levantStar(User $finance, callable $party, CarbonImmutable $today): void
    {
        $levant = Operation::query()->where('title', 'MV Levant Star — steam coal')->sole();
        $charter = Contract::query()->where('reference', 'CP-LEVANT-2026-09')->sole();
        $tonnes = Quantity::of('30250', UnitOfMeasure::MetricTonne);

        app(SaveCost::class)($finance, $levant, new CostData(
            category: CostCategory::Freight, status: CostStatus::Confirmed, description: 'Voyage charter freight, 30,250 t at 17.25 USD/t',
            amount: '521812.5000', currency: 'USD', incurredOn: $today->subDays(6), counterparty: $party('Marmara Bulk Carriers'), contract: $charter,
            quantity: $tonnes, unitRate: '17.2500', unit: UnitOfMeasure::MetricTonne->value,
        ));
        foreach ([
            [CostCategory::PortCharges, CostStatus::Estimated, 'Port dues and pilotage Iskenderun (agent\'s proforma)', '2410800.0000', 'TRY', 'Hatay Port Agency'],
            [CostCategory::Stevedoring, CostStatus::Estimated, 'Discharge gangs, 6 shifts estimated', '57600.0000', 'USD', 'Körfez Stevedoring'],
            [CostCategory::Survey, CostStatus::Confirmed, 'Draft surveys at both ends', '4600.0000', 'USD', 'Levant Survey Services'],
            [CostCategory::Agency, CostStatus::Estimated, 'Agency fee', '2750.0000', 'USD', 'Hatay Port Agency'],
            // FIOS charter: the trimmers at Taranto were on our account.
            [CostCategory::Stevedoring, CostStatus::Confirmed, 'Trimming at Taranto (FIOS, charterers\' account)', '9075.0000', 'USD', 'Körfez Stevedoring'],
        ] as [$category, $status, $description, $amount, $currency, $counterparty]) {
            app(SaveCost::class)($finance, $levant, new CostData(category: $category, status: $status, description: $description,
                amount: $amount, currency: $currency, incurredOn: $today->subDay(), counterparty: $party($counterparty)));
        }

        $cargo = app(SaveInvoice::class)($finance, $levant, new InvoiceData(
            direction: InvoiceDirection::Payable, stage: InvoiceStage::Provisional, counterparty: $party('Mediterranean Coal Trading'),
            number: 'MCT-2026-2318', issueDate: $today->subDays(5), currency: 'USD', dueDate: $today->addDays(25),
            contract: Contract::query()->where('reference', 'MCT-ATL-2026-038')->sole(),
            notes: 'Provisional on the bill of lading at the API2 average of the previous month; final on the published BL-month average.',
        ));
        app(SaveInvoiceLine::class)($cargo, new InvoiceLineData(category: CostCategory::Cargo, description: 'Steam coal 30,250 t at 97.10 USD/t (provisional API2 less 2.25)',
            amount: '2937275.0000', quantity: $tonnes, unit: UnitOfMeasure::MetricTonne->value, unitPrice: '97.1000'));
        app(TransitionInvoice::class)($finance, $cargo, InvoiceStatus::Received);
        app(TransitionInvoice::class)($finance, $cargo, InvoiceStatus::Approved);

        $sales = Contract::query()->where('reference', 'ATL-ISC-2026-121')->sole();
        app(TransitionInvoice::class)($finance, app(GenerateSalesInvoice::class)($finance, $levant, $sales, InvoiceStage::Provisional)['invoice'], InvoiceStatus::Issued);
        app(SyncDerivedCosts::class)($finance, $levant);
    }

    /**
     * Both ships' freight, the port bill, the supplier's final invoice approved, our final sales invoice on the outturn
     * surveys issued, and the haulage invoice that matched the tariff to the cent.
     *
     * @param  callable(string): Counterparty  $party
     */
    private function splitCargo(User $finance, callable $party, CarbonImmutable $today): void
    {
        $split = Operation::query()->where('title', 'Split cargo — steam coal off two ships')->sole();

        foreach ([
            [CostCategory::Freight, CostStatus::Confirmed, 'Freight MV Toros, 9,000 t at 16.80 USD/t', '151200.0000', 'USD', 'Marmara Bulk Carriers', 8],
            [CostCategory::Freight, CostStatus::Confirmed, 'Freight MV Kilikya, 6,000 t at 17.40 USD/t', '104400.0000', 'USD', 'Marmara Bulk Carriers', 8],
            [CostCategory::PortCharges, CostStatus::Confirmed, 'Port dues and pilotage Iskenderun, two calls', '1986400.0000', 'TRY', 'Hatay Port Agency', 1],
            [CostCategory::Stevedoring, CostStatus::Confirmed, 'Discharge gangs, both ships', '41250.0000', 'USD', 'Körfez Stevedoring', 1],
            [CostCategory::Survey, CostStatus::Confirmed, 'Four draft surveys', '6800.0000', 'USD', 'Levant Survey Services', 1],
            [CostCategory::Agency, CostStatus::Confirmed, 'Agency fee, two calls', '4800.0000', 'USD', 'Hatay Port Agency', 1],
            // Sold delivered at the stockyard, so the cargo travels at our risk until it is there.
            [CostCategory::Insurance, CostStatus::Confirmed, 'Cargo insurance to the steel works, ICC (A), 110 % of value', '1580.0000', 'USD', 'Ege Freight Brokers', 9],
        ] as [$category, $status, $description, $amount, $currency, $counterparty, $daysBack]) {
            app(SaveCost::class)($finance, $split, new CostData(category: $category, status: $status, description: $description,
                amount: $amount, currency: $currency, incurredOn: $today->subDays($daysBack), counterparty: $party($counterparty)));
        }

        $cargo = app(SaveInvoice::class)($finance, $split, new InvoiceData(
            direction: InvoiceDirection::Payable, stage: InvoiceStage::Final, counterparty: $party('Mediterranean Coal Trading'),
            number: 'MCT-2026-2264', issueDate: $today->subDays(8), currency: 'USD', dueDate: $today->addDays(22),
            contract: Contract::query()->where('reference', 'MCT-ATL-2026-035')->sole(),
        ));
        app(SaveInvoiceLine::class)($cargo, new InvoiceLineData(category: CostCategory::Cargo, description: 'Steam coal 15,000 t at 95.25 USD/t, two bills of lading',
            amount: '1428750.0000', quantity: Quantity::of('15000', UnitOfMeasure::MetricTonne), unit: UnitOfMeasure::MetricTonne->value, unitPrice: '95.2500'));
        app(TransitionInvoice::class)($finance, $cargo, InvoiceStatus::Received);
        app(TransitionInvoice::class)($finance, $cargo, InvoiceStatus::Approved);

        $sales = Contract::query()->where('reference', 'ATL-ISC-2026-118')->sole();
        app(TransitionInvoice::class)($finance, app(GenerateSalesInvoice::class)($finance, $split, $sales, InvoiceStage::Final)['invoice'], InvoiceStatus::Issued);

        app(SyncDerivedCosts::class)($finance, $split);
        $expected = Cost::query()->where('operation_id', $split->id)->where('category', CostCategory::InlandTransport)
            ->where('source', CostSource::CarrierRate)->where('counterparty_id', $party('Anadolu Lojistik')->id)->first();
        if ($expected !== null) {
            $haulage = app(SaveInvoice::class)($finance, $split, new InvoiceData(
                direction: InvoiceDirection::Payable, stage: InvoiceStage::Final, counterparty: $party('Anadolu Lojistik'), number: 'AL-2026-1203',
                issueDate: $today, currency: 'USD', dueDate: $today->addDays(30),
            ));
            app(SaveInvoiceLine::class)($haulage, new InvoiceLineData(category: CostCategory::InlandTransport, description: 'Coal haulage port → steel works, both ships', amount: $expected->amount));
            app(TransitionInvoice::class)($finance, $haulage, InvoiceStatus::Received);
            app(TransitionInvoice::class)($finance, $haulage, InvoiceStatus::Approved);
            app(SyncDerivedCosts::class)($finance, $split);
        }
    }

    /**
     * The wheat cargo is not fixed yet: what the desk expects it to cost, all estimates.
     *
     * @param  callable(string): Counterparty  $party
     */
    private function wheat(User $finance, callable $party, CarbonImmutable $today): void
    {
        $wheat = Operation::query()->where('title', 'Wheat spot cargo')->sole();
        foreach ([
            [CostCategory::Freight, 'Freight estimate Novorossiysk → Mersin, 8,500 t at about 24 USD/t (broker\'s indication)', '204000.0000', 'USD', 'Ege Freight Brokers'],
            [CostCategory::Survey, 'Load and discharge surveys, estimate', '3200.0000', 'USD', 'Levant Survey Services'],
            [CostCategory::Insurance, 'Cargo insurance, estimate', '2350.0000', 'USD', 'Ege Freight Brokers'],
            [CostCategory::PortCharges, 'Port dues Mersin, estimate', '985000.0000', 'TRY', 'Hatay Port Agency'],
        ] as [$category, $description, $amount, $currency, $counterparty]) {
            app(SaveCost::class)($finance, $wheat, new CostData(category: $category, status: CostStatus::Estimated, description: $description,
                amount: $amount, currency: $currency, incurredOn: $today, counterparty: $party($counterparty)));
        }
    }
}
