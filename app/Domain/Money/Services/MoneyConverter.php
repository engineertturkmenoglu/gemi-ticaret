<?php

declare(strict_types=1);

namespace App\Domain\Money\Services;

use App\Domain\Money\Exceptions\MissingExchangeRate;
use App\Domain\Money\ValueObjects\ConvertedMoney;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Money\ValueObjects\Money;
use Carbon\CarbonImmutable;

/**
 * Converts money using a stored rate of a given date — never an implicit or hard-coded one.
 */
final readonly class MoneyConverter
{
    public function __construct(
        private ExchangeRateRepository $rates,
        private CurrencyConverter $converter,
    ) {}

    public function convert(Money $money, string $targetCurrency, CarbonImmutable $on, ?string $source = null): ConvertedMoney
    {
        if ($money->currency === strtoupper($targetCurrency)) {
            return $this->converter->convert($money, $targetCurrency);
        }

        $rate = $this->rates->find($money->currency, $targetCurrency, $on, $source)
            ?? throw MissingExchangeRate::for($money->currency, strtoupper($targetCurrency));

        return $this->converter->convert($money, $targetCurrency, $rate);
    }

    /**
     * Convert with the rate the record was booked at, when it has one and it is the right pair; a
     * booking of EUR→USD says nothing about EUR→TRY, so that falls back to the stored table.
     */
    public function tryConvertBooked(Money $money, ?ExchangeRate $booked, string $targetCurrency, CarbonImmutable $on): ?ConvertedMoney
    {
        $target = strtoupper($targetCurrency);

        if ($booked !== null && $money->currency !== $target
            && (($booked->base === $money->currency && $booked->quote === $target)
                || ($booked->quote === $money->currency && $booked->base === $target))) {
            return $this->converter->convert($money, $target, $booked);
        }

        return $this->tryConvert($money, $target, $on);
    }

    public function tryConvert(Money $money, string $targetCurrency, CarbonImmutable $on, ?string $source = null): ?ConvertedMoney
    {
        try {
            return $this->convert($money, $targetCurrency, $on, $source);
        } catch (MissingExchangeRate) {
            return null;
        }
    }
}
