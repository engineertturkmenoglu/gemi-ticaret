<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\Services;

use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\RateBasis;
use App\Domain\Finance\Services\CarrierRateResolver;
use App\Domain\Invoicing\Enums\InvoiceDirection;
use App\Domain\Invoicing\ValueObjects\InvoiceComparison;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Models\CaseFile;
use App\Models\Invoice;
use App\Models\LaytimeCalculation;
use App\Models\TransportLeg;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Checks a received invoice against what the records say it should be: inland transport against the carrier tariff and
 * the trips actually made, demurrage against the laytime calculation (or the agreed claim), freight against the charter
 * quantity and rate. Categories without an expectation are reported as such — never silently accepted.
 */
final readonly class InvoiceReconciliation
{
    public function __construct(private CarrierRateResolver $rates) {}

    /**
     * @return array{comparisons: list<InvoiceComparison>, overbilled: bool, tolerance_pct: string}
     */
    public function for(Invoice $invoice): array
    {
        $tolerance = BigDecimal::of((string) config('cargoflow.finance.invoice_tolerance_pct', '1'));
        if ($invoice->direction !== InvoiceDirection::Payable) {
            return ['comparisons' => [], 'overbilled' => false, 'tolerance_pct' => $tolerance->toString()];
        }

        $invoice->loadMissing(['lines', 'operation.commodity', 'operation.loadPort', 'operation.dischargePort', 'counterparty', 'contract']);
        $comparisons = [];

        foreach ($invoice->lines->groupBy(fn ($line) => $line->category->value) as $categoryValue => $lines) {
            $category = CostCategory::from((string) $categoryValue);
            $billed = $lines->reduce(fn (Money $carry, $line) => $carry->plus(Money::of($line->amount, $invoice->currency)), Money::zero($invoice->currency));
            [$expected, $basis] = $this->expected($invoice, $category);

            $within = null;
            if ($expected !== null && $expected->currency === $billed->currency) {
                $allowed = $expected->amount->abs()->multipliedBy($tolerance)->dividedBy(100, Money::SCALE, RoundingMode::HalfUp);
                $within = $billed->minus($expected)->amount->abs()->isLessThanOrEqualTo($allowed);
            } elseif ($expected !== null) {
                $expected = null;
                $basis = 'currency_mismatch';
            }

            $comparisons[] = new InvoiceComparison($category, $billed, $expected, $basis, $within);
        }

        return [
            'comparisons' => $comparisons,
            'overbilled' => array_filter($comparisons, fn (InvoiceComparison $c) => $c->isOverbilled()) !== [],
            'tolerance_pct' => $tolerance->toString(),
        ];
    }

    /**
     * @return array{0: Money|null, 1: string}
     */
    private function expected(Invoice $invoice, CostCategory $category): array
    {
        return match ($category) {
            CostCategory::InlandTransport => $this->expectedInland($invoice),
            CostCategory::Demurrage => $this->expectedDemurrage($invoice),
            CostCategory::Freight => $this->expectedFreight($invoice),
            default => [null, 'no_expectation'],
        };
    }

    /**
     * @return array{0: Money|null, 1: string}
     */
    private function expectedInland(Invoice $invoice): array
    {
        $operation = $invoice->operation;
        $carrier = $invoice->counterparty;
        $total = null;
        $trips = 0;

        foreach ($operation->transportLegs()->where('status', '!=', LegStatus::Cancelled)->where('carrier_id', $carrier->id)
            ->with(['measurements' => fn ($q) => $q->whereNull('superseded_at')->where('point', MeasurementPoint::WeighbridgePort)])->get() as $leg) {
            /** @var TransportLeg $leg */
            if ($leg->departed_at === null) {
                continue;
            }
            $rate = $this->rates->resolve($carrier, $leg->mode, $leg->departed_at, $operation->commodity, $operation->loadPort, $operation->dischargePort, $leg->destination);
            if ($rate === null) {
                continue;
            }
            $port = $leg->measurements->first();
            $value = $rate->basis === RateBasis::PerTrip || $port === null
                ? $rate->money()
                : Money::of($rate->money()->amount->multipliedBy($port->quantity()->in(UnitOfMeasure::MetricTonne, 6, RoundingMode::HalfUp)), $rate->currency, RoundingMode::HalfUp);
            $minimum = $rate->minimum();
            if ($minimum !== null && $value->compareTo($minimum) < 0) {
                $value = $minimum;
            }
            $total = $total === null ? $value : $total->plus($value);
            $trips++;
        }

        return [$total, $trips > 0 ? 'carrier_tariff' : 'no_tariff'];
    }

    /**
     * @return array{0: Money|null, 1: string}
     */
    private function expectedDemurrage(Invoice $invoice): array
    {
        $agreed = CaseFile::query()->where('operation_id', $invoice->operation_id)->where('direction', ClaimDirection::Payable)
            ->whereNotNull('amount_agreed')->latest('id')->first();
        if ($agreed !== null) {
            $money = $agreed->agreed();

            return [$money, 'agreed_claim'];
        }

        $calculation = LaytimeCalculation::query()->where('operation_id', $invoice->operation_id)->latest('id')->first();
        if ($calculation?->demurrage() !== null && $calculation->demurrage_minutes > 0) {
            return [$calculation->demurrage(), 'laytime_calculation'];
        }

        return [null, 'no_expectation'];
    }

    /**
     * @return array{0: Money|null, 1: string}
     */
    private function expectedFreight(Invoice $invoice): array
    {
        $contract = $invoice->contract;
        $unit = UnitOfMeasure::tryFrom((string) $contract?->price_unit);
        $price = $contract?->unitPrice();
        $quantity = $invoice->operation->blQuantity();

        if ($contract?->price_basis !== PriceBasis::Fixed || $price === null || $unit === null || $quantity === null || $unit->dimension() !== $quantity->dimension) {
            return [null, 'no_expectation'];
        }

        return [Money::of($price->amount->multipliedBy($quantity->in($unit, 6, RoundingMode::HalfUp)), $price->currency, RoundingMode::HalfUp), 'charter_freight'];
    }
}
