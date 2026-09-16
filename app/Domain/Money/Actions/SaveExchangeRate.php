<?php

declare(strict_types=1);

namespace App\Domain\Money\Actions;

use App\Domain\Money\Exceptions\InvalidRate;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Models\CurrencyRate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Throwable;

/**
 * Records a company exchange rate. Re-entering the same pair, date and source updates that rate (audited), so a
 * corrected central-bank figure replaces the old one instead of creating an ambiguous second rate.
 */
final readonly class SaveExchangeRate
{
    public function __construct(private ConnectionInterface $db) {}

    public function __invoke(User $actor, string $base, string $quote, string $rate, CarbonImmutable $date, string $source, ?string $notes = null): CurrencyRate
    {
        $source = trim($source);
        try {
            // The value object holds the invariants: known currencies, different pair, positive rate, source given.
            $value = new ExchangeRate($base, $quote, $rate, $source === '' ? 'x' : $source, $date);
        } catch (Throwable) {
            throw new InvalidRate('rate', 'finance.errors.rate');
        }
        if ($source === '') {
            throw new InvalidRate('source', 'finance.errors.source');
        }
        if ($date->greaterThan(CarbonImmutable::now('UTC')->addDay())) {
            throw new InvalidRate('rate_date', 'finance.errors.future_date');
        }

        return $this->db->transaction(function () use ($actor, $value, $source, $notes): CurrencyRate {
            $existing = CurrencyRate::query()->where('base_currency', $value->base)->where('quote_currency', $value->quote)
                ->where('rate_date', $value->date->toDateString())->where('source', $source)
                ->whereNotNull('company_id')->lockForUpdate()->first();

            $model = $existing ?? new CurrencyRate;
            $model->forceFill([
                'base_currency' => $value->base,
                'quote_currency' => $value->quote,
                'rate' => $value->rate->toString(),
                'rate_date' => $value->date->toDateString(),
                'source' => $source,
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'created_by_user_id' => $actor->id,
            ])->save();

            return $model;
        });
    }
}
