<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Finance\Actions\SaveCarrierRate;
use App\Domain\Finance\Actions\SaveCost;
use App\Domain\Finance\Actions\SyncDerivedCosts;
use App\Domain\Finance\DTOs\CarrierRateData;
use App\Domain\Finance\DTOs\CostData;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\CostSource;
use App\Domain\Finance\Enums\CostStatus;
use App\Domain\Finance\Enums\RateBasis;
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
use App\Domain\Money\Actions\SaveExchangeRate;
use App\Domain\Reconciliation\Enums\TransportMode;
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
 * The money side of the demo: rates to convert with, carrier tariffs to expect costs from, the sales invoice
 * we issued for MV Aurora's cargo, and a haulage invoice that bills 6.4 % above the tariff — so the
 * "expected vs billed" check, the overbilling exception and the case it can open are all visible at once.
 */
class DemoFinanceSeeder extends Seeder
{
    public function run(
        TenantContext $tenant,
        SaveExchangeRate $saveRate,
        SaveCarrierRate $saveTariff,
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

        $tenant->runForCompany($atlas, function () use ($atlas, $finance, $saveRate, $saveTariff, $saveCost, $sync, $generate, $saveInvoice, $saveLine, $transition): void {
            $today = CarbonImmutable::parse(CarbonImmutable::now($atlas->default_timezone)->toDateString(), 'UTC');
            $party = fn (string $name): Counterparty => Counterparty::query()->where('name', $name)->sole();

            // Central bank rates for the last few days: without them nothing in another currency can be converted.
            // The lira drifts over the week, so a cost booked earlier is worth something else today —
            // which is exactly what the P&L's FX line has to show.
            foreach ([0 => '40.9000', 1 => '41.1500', 2 => '41.6400', 3 => '41.8000'] as $back => $rate) {
                $saveRate($finance, 'USD', 'TRY', $rate, $today->subDays($back), 'TCMB');
                $saveRate($finance, 'USD', 'EUR', '0.9050', $today->subDays($back), 'ECB');
            }

            // Truck tariffs per tonne: what inland haulage is expected to cost.
            $anadolu = $party('Anadolu Lojistik');
            $hatay = $party('Hatay Nakliyat');
            $saveTariff($finance, new CarrierRateData(carrier: $anadolu, mode: TransportMode::Truck, basis: RateBasis::PerTonne,
                amount: '12.5000', currency: 'USD', validFrom: $today->subMonths(3), minimumCharge: '380.0000', notes: 'Framework agreement 2026, Iskenderun port → steel works.'));
            $saveTariff($finance, new CarrierRateData(carrier: $hatay, mode: TransportMode::Truck, basis: RateBasis::PerTonne,
                amount: '11.8000', currency: 'USD', validFrom: $today->subMonths(3), notes: 'Spot agreement, same route.'));

            $aurora = Operation::query()->where('title', 'MV Aurora — steam coal Q3')->sole();
            $purchase = Contract::query()->where('reference', 'MCT-ATL-2026-031')->first();
            $ege = Operation::query()->where('title', 'MV Ege Trader — steam coal Q2')->first();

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
            if ($ege !== null) {
                $sync($finance, $ege);
            }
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
        });
    }
}
