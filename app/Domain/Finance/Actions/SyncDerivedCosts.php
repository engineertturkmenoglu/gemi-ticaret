<?php

declare(strict_types=1);

namespace App\Domain\Finance\Actions;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\CostSource;
use App\Domain\Finance\Enums\CostStatus;
use App\Domain\Finance\Enums\RateBasis;
use App\Domain\Finance\Services\CarrierRateResolver;
use App\Domain\Invoicing\Enums\InvoiceDirection;
use App\Domain\Invoicing\Enums\InvoiceStage;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Services\InvoiceQuantityResolver;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Domain\Reconciliation\Enums\ReconciliationStage;
use App\Models\CarrierRate;
use App\Models\CaseFile;
use App\Models\Contract;
use App\Models\Cost;
use App\Models\Invoice;
use App\Models\LaytimeCalculation;
use App\Models\Operation;
use App\Models\TransportLeg;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Rebuilds the cost lines that follow from other records, so the P&L never needs re-typing:
 *   laytime calculation → demurrage and despatch in the direction the contract sets (unless a claim covers it)
 *   claim              → payable claims as a cost, recovered receivables as a credit
 *   carrier tariff     → expected inland transport per carrier from the trips actually made
 *   purchase contract  → cost of the cargo itself, fixed price × invoiced quantity
 *   approved invoice   → the actual figure, which replaces the expectation it was measured against
 * Manual lines are never touched; derived lines that no longer apply are removed.
 */
final readonly class SyncDerivedCosts
{
    public function __construct(
        private ConnectionInterface $db,
        private CarrierRateResolver $rates,
        private InvoiceQuantityResolver $quantities,
    ) {}

    /**
     * @return array{written: int, removed: int}
     */
    public function __invoke(User $actor, Operation $operation): array
    {
        $operation->loadMissing(['commodity', 'loadPort', 'dischargePort']);
        $lines = [
            ...$this->fromLaytime($operation),
            ...$this->fromCases($operation),
            ...$this->fromCarrierRates($operation),
            ...$this->fromContract($operation),
            ...$this->fromInvoices($operation),
        ];

        return $this->db->transaction(function () use ($actor, $operation, $lines): array {
            Operation::query()->whereKey($operation->id)->lockForUpdate()->first();

            $keep = [];
            foreach ($lines as $line) {
                $cost = Cost::query()->where('operation_id', $operation->id)
                    ->where('source_type', $line['source_type'])->where('source_id', $line['source_id'])->where('category', $line['category'])->first() ?? new Cost;
                $cost->forceFill([...$line, 'operation_id' => $operation->id, 'created_by_user_id' => $actor->id])->save();
                $keep[] = $cost->id;
            }

            $removed = Cost::query()->where('operation_id', $operation->id)
                ->whereNot('source', CostSource::Manual)
                ->when($keep !== [], fn ($q) => $q->whereNotIn('id', $keep))
                ->get()->each(fn (Cost $cost) => $cost->delete())->count();

            return ['written' => count($lines), 'removed' => $removed];
        });
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fromLaytime(Operation $operation): array
    {
        $claimed = CaseFile::query()->where('operation_id', $operation->id)->whereNotNull('laytime_calculation_id')->pluck('laytime_calculation_id')->all();
        $lines = [];

        foreach (['load', 'discharge'] as $side) {
            /** @var LaytimeCalculation|null $calculation */
            $calculation = LaytimeCalculation::query()->where('operation_id', $operation->id)->where('port_side', $side)->with('contract')->latest('id')->first();
            if ($calculation === null || in_array($calculation->id, $claimed, true)) {
                continue; // a claim (with its agreed figure) supersedes the raw calculation
            }

            $status = $calculation->stage === ReconciliationStage::Final ? CostStatus::Confirmed : CostStatus::Estimated;
            // Who pays follows the contract the laytime was counted under: under a sales contract the buyer owes
            // us the demurrage and we owe the buyer the despatch — the reverse of a charter party or purchase.
            $weSold = $calculation->contract?->contract_type === ContractType::Sales;
            $demurrage = $weSold ? CostCategory::DemurrageReceivable : CostCategory::Demurrage;
            $despatch = $weSold ? CostCategory::DespatchPayable : CostCategory::Despatch;
            foreach ([[$demurrage, $calculation->demurrage(), $calculation->demurrage_minutes], [$despatch, $calculation->despatch(), $calculation->despatch_minutes]] as [$category, $money, $minutes]) {
                if ($money === null || $minutes <= 0) {
                    continue;
                }
                $lines[] = [
                    'category' => $category, 'status' => $status, 'source' => CostSource::Laytime,
                    'source_type' => 'laytime_calculation', 'source_id' => $calculation->id,
                    'counterparty_id' => $calculation->contract?->counterparty_id, 'contract_id' => $calculation->contract_id, 'document_id' => null,
                    'description' => __('finance.derived.laytime', ['side' => __('sof.port_sides.'.$side), 'hours' => BigDecimal::of($minutes)->dividedBy(60, 1, RoundingMode::HalfUp)->toString()]),
                    'amount' => $money->toStorage(), 'currency' => $money->currency,
                    'dimension' => null, 'quantity_base' => null, 'unit_rate' => null, 'unit' => null,
                    'incurred_on' => $calculation->ended_at->toDateString(),
                    // The derived line is valued exactly as the calculation it came from.
                    ...$this->bookedRate($calculation->bookedRate()),
                ];
            }
        }

        return $lines;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function fromCases(Operation $operation): array
    {
        $lines = [];

        foreach (CaseFile::query()->where('operation_id', $operation->id)->with('contract')->get() as $case) {
            $payable = $case->direction === ClaimDirection::Payable;
            $amount = $payable
                ? ($case->agreed() ?? $case->claimed())
                : ($case->recovered()->amount->isPositive() ? $case->recovered() : null);
            if ($amount === null || ! $amount->amount->isPositive() || $case->status === CaseStatus::WrittenOff && $payable) {
                continue;
            }

            $category = match (true) {
                ! $payable => CostCategory::ClaimRecovery,
                $case->type === CaseType::Demurrage => CostCategory::Demurrage,
                $case->type === CaseType::Deadfreight => CostCategory::Deadfreight,
                default => CostCategory::CargoLoss,
            };

            $lines[] = [
                'category' => $category,
                'status' => match (true) {
                    $case->status === CaseStatus::Recovered => CostStatus::Settled,
                    $case->amount_agreed !== null => CostStatus::Confirmed,
                    default => CostStatus::Estimated,
                },
                'source' => CostSource::Claim, 'source_type' => 'case_file', 'source_id' => $case->id,
                'counterparty_id' => $case->counterparty_id, 'contract_id' => $case->contract_id, 'document_id' => null,
                'description' => __('finance.derived.claim', ['reference' => $case->reference, 'title' => $case->title]),
                'amount' => $amount->toStorage(), 'currency' => $amount->currency,
                'dimension' => $case->dimension, 'quantity_base' => $case->quantity_base, 'unit_rate' => null, 'unit' => null,
                ...$this->bookedRate($case->bookedRate()),
                'incurred_on' => ($case->agreed_on ?? $case->submitted_at ?? $case->created_at ?? CarbonImmutable::now('UTC'))->toDateString(),
            ];
        }

        return $lines;
    }

    /**
     * Expected inland transport: each trip at the carrier's tariff of its departure date, per tonne (with any minimum
     * charge) or per trip, summed per carrier.
     *
     * @return list<array<string, mixed>>
     */
    private function fromCarrierRates(Operation $operation): array
    {
        // An approved invoice from a carrier is the real figure; drop the tariff expectation for that carrier.
        $invoiced = $this->invoicedBy($operation, CostCategory::InlandTransport);
        $totals = [];

        $operation->transportLegs()->where('status', '!=', LegStatus::Cancelled)->whereNotNull('carrier_id')
            ->with(['carrier.typeAssignments', 'measurements' => fn ($q) => $q->whereNull('superseded_at')->where('point', MeasurementPoint::WeighbridgePort)])
            ->chunk(300, function ($legs) use ($operation, $invoiced, &$totals): void {
                /** @var TransportLeg $leg */
                foreach ($legs as $leg) {
                    $carrier = $leg->carrier;
                    $port = $leg->measurements->first();
                    if ($carrier === null || $leg->departed_at === null || in_array($carrier->id, $invoiced, true)) {
                        continue;
                    }
                    $rate = $this->rates->resolve($carrier, $leg->mode, $leg->departed_at, $operation->commodity, $operation->loadPort, $operation->dischargePort, $leg->destination);
                    if ($rate === null) {
                        continue;
                    }

                    $value = $rate->basis === RateBasis::PerTrip || $port === null
                        ? $rate->money()
                        : Money::of($rate->money()->amount->multipliedBy($port->quantity()->in(UnitOfMeasure::MetricTonne, 6, RoundingMode::HalfUp)), $rate->currency, RoundingMode::HalfUp);
                    $minimum = $rate->minimum();
                    if ($minimum !== null && $value->compareTo($minimum) < 0) {
                        $value = $minimum;
                    }

                    $key = $carrier->id.'|'.$rate->currency;
                    $totals[$key] ??= ['carrier' => $carrier->id, 'currency' => $rate->currency, 'trips' => 0, 'amount' => Money::zero($rate->currency), 'quantity' => Quantity::zero(Dimension::Mass), 'rate' => $rate];
                    $totals[$key]['trips']++;
                    $totals[$key]['amount'] = $totals[$key]['amount']->plus($value);
                    if ($port !== null) {
                        $totals[$key]['quantity'] = $totals[$key]['quantity']->plus($port->quantity());
                    }
                }
            });

        $lines = [];
        foreach ($totals as $total) {
            /** @var CarrierRate $rate */
            $rate = $total['rate'];
            $lines[] = [
                'category' => CostCategory::InlandTransport, 'status' => CostStatus::Estimated, 'source' => CostSource::CarrierRate,
                'source_type' => 'counterparty', 'source_id' => $total['carrier'],
                'counterparty_id' => $total['carrier'], 'contract_id' => null, 'document_id' => null,
                'description' => __('finance.derived.carrier', ['trips' => $total['trips'], 'basis' => $rate->basis->label(), 'rate' => $rate->money()->format()]),
                'amount' => $total['amount']->toStorage(), 'currency' => $total['currency'],
                'dimension' => Dimension::Mass->value, 'quantity_base' => $total['quantity']->toStorage(),
                'unit_rate' => $rate->amount, 'unit' => $rate->basis === RateBasis::PerTonne ? UnitOfMeasure::MetricTonne->value : null,
                'incurred_on' => CarbonImmutable::now('UTC')->toDateString(),
            ];
        }

        return $lines;
    }

    /**
     * Approved (or paid) payable invoices are actual costs, one line per invoice line.
     *
     * @return list<array<string, mixed>>
     */
    private function fromInvoices(Operation $operation): array
    {
        $lines = [];

        foreach (Invoice::query()->where('operation_id', $operation->id)->where('direction', InvoiceDirection::Payable)
            ->whereIn('status', [InvoiceStatus::Approved, InvoiceStatus::Paid])->with('lines')->get() as $invoice) {
            foreach ($invoice->lines as $line) {
                $lines[] = [
                    'category' => $line->category,
                    'status' => $invoice->status === InvoiceStatus::Paid ? CostStatus::Settled : CostStatus::Confirmed,
                    'source' => CostSource::Invoice, 'source_type' => 'invoice_line', 'source_id' => $line->id,
                    'counterparty_id' => $invoice->counterparty_id, 'contract_id' => $invoice->contract_id, 'document_id' => $invoice->document_id,
                    'description' => __('finance.derived.invoice', ['number' => $invoice->number, 'description' => $line->description]),
                    'amount' => $line->amount, 'currency' => $invoice->currency,
                    'dimension' => $line->dimension?->value, 'quantity_base' => $line->quantity_base,
                    'unit_rate' => $line->unit_price, 'unit' => $line->unit,
                    'incurred_on' => $invoice->issue_date->toDateString(),
                ];
            }
        }

        return $lines;
    }

    /**
     * The cargo itself: the purchase contract's fixed price on the quantity we would invoice (outturn if we have it,
     * else the bill of lading). A formula price is left out — a guessed index is not a cost.
     *
     * @return list<array<string, mixed>>
     */
    private function fromContract(Operation $operation): array
    {
        /** @var Contract|null $purchase */
        $purchase = $operation->contracts()->where('contract_type', ContractType::Purchase)
            ->where('status', '!=', ContractStatus::Terminated)->with('counterparty')->orderBy('id')->first();
        $price = $purchase?->unitPrice();
        $unit = UnitOfMeasure::tryFrom((string) $purchase?->price_unit);
        if ($purchase === null || $purchase->price_basis !== PriceBasis::Fixed || $price === null || $unit === null) {
            return [];
        }

        // The final stage falls back to the bill of lading when there is no outturn yet; only a real outturn confirms.
        $basis = $this->quantities->for($operation, InvoiceStage::Final);
        if ($basis === null || $basis['quantity']->dimension !== $unit->dimension()
            || in_array($purchase->counterparty_id, $this->invoicedBy($operation, CostCategory::Cargo), true)) {
            return [];
        }

        $quantity = $basis['quantity'];
        $amount = Money::of($price->amount->multipliedBy($quantity->in($unit, 6, RoundingMode::HalfUp)), $price->currency, RoundingMode::HalfUp);

        return [[
            'category' => CostCategory::Cargo,
            'status' => in_array($basis['basis'], ['discharge_draft_survey', 'discharge_tally', 'weighbridge_total'], true) ? CostStatus::Confirmed : CostStatus::Estimated,
            'source' => CostSource::Contract, 'source_type' => 'contract', 'source_id' => $purchase->id,
            'counterparty_id' => $purchase->counterparty_id, 'contract_id' => $purchase->id, 'document_id' => null,
            'description' => __('finance.derived.cargo', ['reference' => $purchase->reference, 'basis' => __('invoices.bases.'.$basis['basis'])]),
            'amount' => $amount->toStorage(), 'currency' => $amount->currency,
            'dimension' => $quantity->dimension->value, 'quantity_base' => $quantity->toStorage(),
            'unit_rate' => $price->toStorage(), 'unit' => $unit->value,
            'incurred_on' => ($operation->bl_date ?? $operation->created_at ?? CarbonImmutable::now('UTC'))->toDateString(),
        ]];
    }

    /**
     * A derived line carries the rate its source was booked at, so the result values it exactly as the
     * claim or the calculation it came from.
     *
     * @return array<string, string|null>
     */
    private function bookedRate(?ExchangeRate $rate): array
    {
        return [
            'exchange_rate' => $rate?->rate->toScale(ExchangeRate::SCALE)->toString(),
            'exchange_rate_to' => $rate?->quote,
            'exchange_rate_source' => $rate?->source,
        ];
    }

    /**
     * Counterparties whose approved or paid invoice already bills this category, so the expectation can step aside.
     *
     * @return array<int, int>
     */
    private function invoicedBy(Operation $operation, CostCategory $category): array
    {
        return Invoice::query()->where('operation_id', $operation->id)->where('direction', InvoiceDirection::Payable)
            ->whereIn('status', [InvoiceStatus::Approved, InvoiceStatus::Paid])
            ->whereHas('lines', fn ($q) => $q->where('category', $category))
            ->pluck('counterparty_id')->map(fn ($id) => (int) $id)->values()->toArray();
    }
}
