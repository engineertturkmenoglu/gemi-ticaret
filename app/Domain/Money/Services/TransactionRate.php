<?php

declare(strict_types=1);

namespace App\Domain\Money\Services;

use App\Domain\Money\Exceptions\InvalidExchangeRate;
use App\Domain\Money\ValueObjects\BookedRate;
use App\Domain\Money\ValueObjects\ExchangeRate;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * The rate a transaction is booked at. A person chooses it at the moment of the transaction — the
 * bank's rate of that day, the customs rate, a rate agreed in the contract — and it is kept on the
 * record. When nobody types one, the rate stored for that date is used and recorded as such, so
 * every converted figure can still say where its rate came from.
 */
final readonly class TransactionRate
{
    public const string MANUAL = 'manual';

    public const string STORED = 'stored';

    public function __construct(private ExchangeRateRepository $rates) {}

    /**
     * What to offer the person before they type: the rate the table holds for that day, if any.
     */
    public function suggest(string $base, string $quote, CarbonImmutable $on): ?ExchangeRate
    {
        return strtoupper($base) === strtoupper($quote) ? null : $this->rates->find($base, $quote, $on);
    }

    /**
     * The rate to store with the record: what the person typed, else the rate already booked on it —
     * editing an unrelated field must never silently re-value a transaction — else what the table
     * holds, else none, in which case the figure stays in its own currency and says so.
     *
     * @param  ExchangeRate|null  $booked  the rate already on the record, if it has one
     *
     * @throws InvalidExchangeRate when a person typed something that is not a positive number
     */
    public function resolve(string $base, string $quote, CarbonImmutable $on, ?string $typed, ?ExchangeRate $booked = null): ?BookedRate
    {
        if (strtoupper($base) === strtoupper($quote)) {
            return null;
        }

        if ($typed === null || trim($typed) === '') {
            if ($booked !== null && $booked->base === strtoupper($base) && $booked->quote === strtoupper($quote)) {
                return new BookedRate($booked, $booked->source);
            }

            $stored = $this->suggest($base, $quote, $on);

            return $stored === null ? null : new BookedRate($stored, self::STORED);
        }

        try {
            $rate = BigDecimal::of(trim($typed));
        } catch (Throwable) {
            throw new InvalidExchangeRate('An exchange rate must be a number.');
        }

        if (! $rate->isPositive()) {
            throw new InvalidExchangeRate('An exchange rate must be positive.');
        }

        return new BookedRate(new ExchangeRate($base, $quote, $rate, self::MANUAL, $on), self::MANUAL);
    }
}
