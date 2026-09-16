<?php

declare(strict_types=1);

namespace App\Domain\Money\Services;

use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Models\CurrencyRate;
use Carbon\CarbonImmutable;

/**
 * Finds the rate to use for a conversion: the pair (or its inverse) on that date, else the latest rate before it
 * within the configured window. A company's own rate beats a platform rate of the same date.
 */
final class ExchangeRateRepository
{
    public function find(string $base, string $quote, CarbonImmutable $on, ?string $source = null): ?ExchangeRate
    {
        $base = strtoupper($base);
        $quote = strtoupper($quote);
        if ($base === $quote) {
            return null;
        }

        $window = (int) config('cargoflow.finance.rate_fallback_days', 7);
        $direct = $this->query($base, $quote, $on, $window, $source);
        $inverse = $this->query($quote, $base, $on, $window, $source);

        // Whichever is closer to the requested date; a direct quote wins a tie.
        if ($direct !== null && ($inverse === null || $direct->rate_date->greaterThanOrEqualTo($inverse->rate_date))) {
            return $direct->toValueObject();
        }

        return $inverse?->toValueObject()->inverse();
    }

    private function query(string $base, string $quote, CarbonImmutable $on, int $window, ?string $source): ?CurrencyRate
    {
        return CurrencyRate::query()
            ->where('base_currency', $base)->where('quote_currency', $quote)
            ->whereBetween('rate_date', [$on->subDays($window)->toDateString(), $on->toDateString()])
            ->when($source !== null, fn ($q) => $q->where('source', $source))
            ->orderByDesc('rate_date')
            ->orderByRaw('company_id is null')
            ->orderByDesc('id')
            ->first();
    }
}
