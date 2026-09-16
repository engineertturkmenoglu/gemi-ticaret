<?php

declare(strict_types=1);

namespace App\Domain\Money\Services;

use App\Domain\Money\Exceptions\MissingExchangeRate;
use App\Domain\Money\ValueObjects\ConvertedMoney;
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

    public function tryConvert(Money $money, string $targetCurrency, CarbonImmutable $on, ?string $source = null): ?ConvertedMoney
    {
        try {
            return $this->convert($money, $targetCurrency, $on, $source);
        } catch (MissingExchangeRate) {
            return null;
        }
    }
}
