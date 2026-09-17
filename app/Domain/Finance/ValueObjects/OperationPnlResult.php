<?php

declare(strict_types=1);

namespace App\Domain\Finance\ValueObjects;

use App\Domain\Money\ValueObjects\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * The result of one operation: revenue, costs and credits at the rates of their own dates, the same lines
 * revalued at the report date, and the difference between the two as an explicit FX gain/loss line.
 * Lines whose rate is missing are listed, never rolled into a total as if they were zero.
 */
final readonly class OperationPnlResult
{
    public Money $revenue;

    public Money $cost;

    public Money $credit;

    /** Revenue − costs + credits, each line at the rate of its own date. */
    public Money $result;

    /** What rate movement since each line's date does to that result. */
    public Money $fxEffect;

    /** The result if every line were valued at the report date instead. */
    public Money $resultAtClosing;

    public ?BigDecimal $marginPct;

    /**
     * @param  list<PnlLine>  $lines
     * @param  list<PnlLine>  $unconverted  lines with no rate for their currency
     * @param  array<string, string>  $exposure  net amount per original currency, signed towards the result
     */
    public function __construct(
        public string $currency,
        public CarbonImmutable $asOf,
        public array $lines,
        public array $unconverted,
        public array $exposure,
    ) {
        $zero = Money::zero($currency);
        $revenue = $cost = $credit = $fx = $zero;

        foreach ($lines as $line) {
            $historical = $line->historical;
            $effect = $line->fxEffect();
            if ($historical === null || $effect === null) {
                continue;
            }
            match ($line->section->value) {
                'revenue' => $revenue = $revenue->plus($historical->converted),
                'cost' => $cost = $cost->plus($historical->converted),
                default => $credit = $credit->plus($historical->converted),
            };
            $fx = $fx->plus($line->section->sign() === 1 ? $effect : $effect->negated());
        }

        $this->revenue = $revenue;
        $this->cost = $cost;
        $this->credit = $credit;
        $this->result = $revenue->minus($cost)->plus($credit);
        $this->fxEffect = $fx;
        $this->resultAtClosing = $this->result->plus($fx);
        $this->marginPct = $revenue->isZero()
            ? null
            : $this->result->amount->multipliedBy(100)->dividedBy($revenue->amount, 2, RoundingMode::HalfUp);
    }

    /**
     * @return list<PnlLine>
     */
    public function section(string $section): array
    {
        return array_values(array_filter($this->lines, fn (PnlLine $line) => $line->section->value === $section));
    }

    public function hasFxEffect(): bool
    {
        return ! $this->fxEffect->isZero();
    }
}
