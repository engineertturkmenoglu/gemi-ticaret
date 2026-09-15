<?php

declare(strict_types=1);

namespace App\Domain\Money\Services;

use App\Domain\Money\Exceptions\CurrencyMismatch;
use App\Domain\Money\Exceptions\MissingExchangeRate;
use App\Domain\Money\ValueObjects\ConvertedMoney;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Money\ValueObjects\Money;
use Brick\Math\RoundingMode;

/**
 * Deterministic currency conversion with an explicit rate only. There is deliberately no
 * "look up the latest rate" here: callers must choose and record the rate (source + date).
 */
final class CurrencyConverter
{
    public function convert(Money $money, string $targetCurrency, ?ExchangeRate $rate = null): ConvertedMoney
    {
        $target = Money::zero($targetCurrency)->currency;

        if ($money->currency === $target) {
            return new ConvertedMoney($money, $money, null);
        }

        if ($rate === null) {
            throw MissingExchangeRate::for($money->currency, $target);
        }

        $converted = match (true) {
            $rate->base === $money->currency && $rate->quote === $target => $money->amount->multipliedBy($rate->rate),
            $rate->quote === $money->currency && $rate->base === $target => $money->amount->dividedBy($rate->rate, ExchangeRate::SCALE + Money::SCALE, RoundingMode::HalfUp),
            default => throw CurrencyMismatch::between($money->currency.'→'.$target, $rate->base.'/'.$rate->quote),
        };

        return new ConvertedMoney($money, Money::of($converted, $target, RoundingMode::HalfUp), $rate);
    }
}
