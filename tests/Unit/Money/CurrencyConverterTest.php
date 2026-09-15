<?php

declare(strict_types=1);

namespace Tests\Unit\Money;

use App\Domain\Money\Exceptions\CurrencyMismatch;
use App\Domain\Money\Exceptions\InvalidExchangeRate;
use App\Domain\Money\Exceptions\MissingExchangeRate;
use App\Domain\Money\Services\CurrencyConverter;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Money\ValueObjects\Money;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class CurrencyConverterTest extends TestCase
{
    private function usdTry(string $rate = '41.2350'): ExchangeRate
    {
        return new ExchangeRate('USD', 'TRY', $rate, 'CBRT indicative', CarbonImmutable::parse('2026-09-14'));
    }

    #[Test]
    public function converting_without_a_rate_is_refused(): void
    {
        $this->expectException(MissingExchangeRate::class);

        (new CurrencyConverter)->convert(Money::of('100', 'USD'), 'TRY');
    }

    #[Test]
    public function same_currency_needs_no_rate(): void
    {
        $result = (new CurrencyConverter)->convert(Money::of('100', 'USD'), 'usd');

        $this->assertTrue($result->converted->equals($result->original));
        $this->assertNull($result->rate);
    }

    #[Test]
    public function base_to_quote_multiplies_and_keeps_the_evidence(): void
    {
        $result = (new CurrencyConverter)->convert(Money::of('1250.50', 'USD'), 'TRY', $this->usdTry());

        $this->assertSame('51564.3675', $result->converted->toStorage());
        $this->assertSame('TRY', $result->converted->currency);
        $this->assertSame('1250.5000', $result->original->toStorage());
        $this->assertSame('USD', $result->original->currency);
        $this->assertSame(
            ['base' => 'USD', 'quote' => 'TRY', 'rate' => '41.2350000000', 'source' => 'CBRT indicative', 'date' => '2026-09-14'],
            $result->rate?->jsonSerialize(),
        );
    }

    #[Test]
    public function quote_to_base_divides_with_half_up_rounding(): void
    {
        $result = (new CurrencyConverter)->convert(Money::of('100000', 'TRY'), 'USD', $this->usdTry());

        // 100000 / 41.235 = 2425.12428...
        $this->assertSame('2425.1243', $result->converted->toStorage());
    }

    #[Test]
    public function a_rate_for_other_currencies_is_rejected(): void
    {
        $this->expectException(CurrencyMismatch::class);

        (new CurrencyConverter)->convert(Money::of('100', 'EUR'), 'TRY', $this->usdTry());
    }

    #[Test]
    public function the_inverse_rate_is_explicit_and_keeps_source_and_date(): void
    {
        $inverse = $this->usdTry('40')->inverse();

        $this->assertSame('TRY', $inverse->base);
        $this->assertSame('0.0250000000', $inverse->rate->toString());
        $this->assertSame('CBRT indicative', $inverse->source);
    }

    #[Test]
    public function invalid_rates_are_rejected(): void
    {
        foreach ([['USD', 'USD', '1', 'x'], ['USD', 'EUR', '0', 'x'], ['USD', 'EUR', '-1.2', 'x'], ['USD', 'EUR', '1.1', '  ']] as [$base, $quote, $rate, $source]) {
            try {
                new ExchangeRate($base, $quote, $rate, $source, CarbonImmutable::now());
                $this->fail("Rate {$base}/{$quote} {$rate} '{$source}' should be invalid.");
            } catch (InvalidExchangeRate) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
