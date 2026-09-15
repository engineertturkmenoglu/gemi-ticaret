<?php

declare(strict_types=1);

namespace App\Domain\Money\ValueObjects;

use App\Domain\Money\Exceptions\CurrencyMismatch;
use App\Support\Numbers\LocaleDecimalFormatter;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use JsonSerializable;
use Stringable;
use Symfony\Component\Intl\Currencies;

/**
 * An amount in one ISO 4217 currency, held at the storage scale of DECIMAL(20,4) (ADR-012).
 * Floats are rejected by type; there is no implicit conversion between currencies.
 */
final readonly class Money implements JsonSerializable, Stringable
{
    public const int SCALE = 4;

    private function __construct(
        public BigDecimal $amount,
        public string $currency,
    ) {}

    /**
     * @param  BigNumber|int|string  $amount  a decimal string such as "1250.50" (never a float)
     */
    public static function of(BigNumber|int|string $amount, string $currency, RoundingMode $rounding = RoundingMode::Unnecessary): self
    {
        $currency = strtoupper($currency);

        if (preg_match('/^[A-Z]{3}$/', $currency) !== 1 || ! Currencies::exists($currency)) {
            throw new InvalidArgumentException("Unknown ISO 4217 currency [{$currency}].");
        }

        return new self(BigDecimal::of($amount)->toScale(self::SCALE, $rounding), $currency);
    }

    public static function zero(string $currency): self
    {
        return self::of(0, $currency);
    }

    public function plus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount->plus($other->amount), $this->currency);
    }

    public function minus(self $other): self
    {
        $this->assertSameCurrency($other);

        return new self($this->amount->minus($other->amount), $this->currency);
    }

    /**
     * @param  BigNumber|int|string  $factor  e.g. a quantity in tonnes or a percentage as a decimal
     */
    public function multipliedBy(BigNumber|int|string $factor, RoundingMode $rounding = RoundingMode::HalfUp): self
    {
        return new self($this->amount->multipliedBy($factor)->toScale(self::SCALE, $rounding), $this->currency);
    }

    public function negated(): self
    {
        return new self($this->amount->negated(), $this->currency);
    }

    public function isZero(): bool
    {
        return $this->amount->isZero();
    }

    public function isNegative(): bool
    {
        return $this->amount->isNegative();
    }

    public function compareTo(self $other): int
    {
        $this->assertSameCurrency($other);

        return $this->amount->compareTo($other->amount);
    }

    public function equals(self $other): bool
    {
        return $this->currency === $other->currency && $this->amount->isEqualTo($other->amount);
    }

    /**
     * The value written to a DECIMAL(20,4) column.
     */
    public function toStorage(): string
    {
        return $this->amount->toString();
    }

    /**
     * Rounded to the currency's minor units for presentation only (HALF_UP).
     */
    public function toMinorUnitsScale(): BigDecimal
    {
        return $this->amount->toScale($this->minorUnits(), RoundingMode::HalfUp);
    }

    public function format(?string $locale = null): string
    {
        return LocaleDecimalFormatter::currency(
            $this->amount,
            $this->minorUnits(),
            $this->currency,
            $locale ?? app()->getLocale(),
        );
    }

    public function __toString(): string
    {
        return $this->toStorage().' '.$this->currency;
    }

    /**
     * @return array{amount: string, currency: string}
     */
    public function jsonSerialize(): array
    {
        return ['amount' => $this->toStorage(), 'currency' => $this->currency];
    }

    /**
     * @return non-negative-int
     */
    private function minorUnits(): int
    {
        return max(0, Currencies::getFractionDigits($this->currency));
    }

    private function assertSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw CurrencyMismatch::between($this->currency, $other->currency);
        }
    }
}
