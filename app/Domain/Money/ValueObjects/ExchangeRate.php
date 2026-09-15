<?php

declare(strict_types=1);

namespace App\Domain\Money\ValueObjects;

use App\Domain\Money\Exceptions\InvalidExchangeRate;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use JsonSerializable;

/**
 * 1 unit of $base = $rate units of $quote, as published by $source for $date.
 * Every cross-currency figure must carry one of these (docs/architecture.md §9).
 */
final readonly class ExchangeRate implements JsonSerializable
{
    public const int SCALE = 10;

    public BigDecimal $rate;

    public string $base;

    public string $quote;

    public function __construct(
        string $base,
        string $quote,
        BigNumber|int|string $rate,
        public string $source,
        public CarbonImmutable $date,
    ) {
        $this->base = Money::zero($base)->currency;
        $this->quote = Money::zero($quote)->currency;
        $this->rate = BigDecimal::of($rate)->toScale(self::SCALE, RoundingMode::HalfUp);

        if ($this->base === $this->quote) {
            throw new InvalidExchangeRate('An exchange rate needs two different currencies.');
        }

        if (! $this->rate->isPositive()) {
            throw new InvalidExchangeRate('An exchange rate must be positive.');
        }

        if (trim($this->source) === '') {
            throw new InvalidExchangeRate('An exchange rate must state its source.');
        }
    }

    public function inverse(): self
    {
        return new self($this->quote, $this->base, BigDecimal::one()->dividedBy($this->rate, self::SCALE, RoundingMode::HalfUp), $this->source, $this->date);
    }

    /**
     * @return array{base: string, quote: string, rate: string, source: string, date: string}
     */
    public function jsonSerialize(): array
    {
        return [
            'base' => $this->base,
            'quote' => $this->quote,
            'rate' => $this->rate->toString(),
            'source' => $this->source,
            'date' => $this->date->toDateString(),
        ];
    }
}
