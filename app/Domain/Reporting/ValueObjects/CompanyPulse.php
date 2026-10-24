<?php

declare(strict_types=1);

namespace App\Domain\Reporting\ValueObjects;

use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reporting\Enums\ReportingPeriod;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What the company did in a window of time: how much work it finished, how much it is carrying now,
 * how much cargo moved, and — for someone who may see money — what it is owed and what it made.
 */
final readonly class CompanyPulse
{
    /**
     * @param  list<array{month: string, label: string, completed: int, delivered: Quantity, trips: int, result: ?Money}>  $series  the last twelve months, oldest first; result only for a reader who may see money
     * @param  list<string>  $gaps
     */
    public function __construct(
        public ReportingPeriod $period,
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public string $currency,
        public int $completed,
        public int $completedBefore,
        public int $active,
        public int $upcoming,
        public Quantity $delivered,
        public Quantity $deliveredBefore,
        public int $trips,
        public int $tripsBefore,
        public int $openExceptions,
        public int $openClaims,
        public int $timeBarsAtRisk,
        public int $invoicesWaiting,
        public Money $claimed,
        public Money $invoicedWaiting,
        public Money $result,
        public bool $showsMoney,
        public array $series,
        public array $gaps,
    ) {}

    /**
     * Change against the same length of window before this one, in per cent. Null when there is
     * nothing to compare against — an empty previous period is not a 100 % rise.
     */
    public function completedChange(): ?BigDecimal
    {
        return $this->change($this->completed, $this->completedBefore);
    }

    public function tripsChange(): ?BigDecimal
    {
        return $this->change($this->trips, $this->tripsBefore);
    }

    public function deliveredChange(): ?BigDecimal
    {
        return $this->deliveredBefore->base->isPositive()
            ? $this->delivered->base->minus($this->deliveredBefore->base)
                ->multipliedBy(100)->dividedBy($this->deliveredBefore->base, 0, RoundingMode::HalfUp)
            : null;
    }

    /**
     * The tallest month in the series, so a chart can scale to it.
     */
    public function peakDelivered(): Quantity
    {
        $peak = null;
        foreach ($this->series as $month) {
            if ($peak === null || $month['delivered']->base->isGreaterThan($peak->base)) {
                $peak = $month['delivered'];
            }
        }

        return $peak ?? $this->delivered;
    }

    /**
     * The largest monthly result either side of zero, so a result chart can scale gains and losses alike.
     */
    public function peakResult(): ?BigDecimal
    {
        $peak = null;
        foreach ($this->series as $month) {
            $amount = $month['result']?->amount->abs();
            if ($amount !== null && ($peak === null || $amount->isGreaterThan($peak))) {
                $peak = $amount;
            }
        }

        return $peak !== null && $peak->isPositive() ? $peak : null;
    }

    public function hasSeries(): bool
    {
        foreach ($this->series as $month) {
            if ($month['completed'] > 0 || $month['delivered']->base->isPositive()) {
                return true;
            }
        }

        return false;
    }

    private function change(int $now, int $before): ?BigDecimal
    {
        return $before > 0
            ? BigDecimal::of($now - $before)->multipliedBy(100)->dividedBy($before, 0, RoundingMode::HalfUp)
            : null;
    }
}
