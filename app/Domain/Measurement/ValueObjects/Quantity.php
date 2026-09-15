<?php

declare(strict_types=1);

namespace App\Domain\Measurement\ValueObjects;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\Exceptions\DimensionMismatch;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use JsonSerializable;

/**
 * A physical quantity normalized to its dimension's base unit (kg, L, piece) at full precision.
 * Calculations happen only here; display units are applied on the way out (ADR-011).
 */
final readonly class Quantity implements JsonSerializable
{
    private function __construct(
        public BigDecimal $base,
        public Dimension $dimension,
    ) {}

    /**
     * @param  BigNumber|int|string  $value  as captured, in $unit (decimal string, never a float)
     */
    public static function of(BigNumber|int|string $value, UnitOfMeasure $unit): self
    {
        return new self(BigDecimal::of($value)->multipliedBy($unit->factorToBase()), $unit->dimension());
    }

    /**
     * Rehydrate from a base-unit DECIMAL column.
     */
    public static function fromStorage(string $base, Dimension $dimension): self
    {
        return new self(BigDecimal::of($base), $dimension);
    }

    public static function zero(Dimension $dimension): self
    {
        return new self(BigDecimal::zero(), $dimension);
    }

    /**
     * @param  non-negative-int  $scale
     */
    public function in(UnitOfMeasure $unit, int $scale, RoundingMode $rounding = RoundingMode::HalfUp): BigDecimal
    {
        $this->assertDimension($unit->dimension());

        return $this->base->dividedBy($unit->factorToBase(), $scale, $rounding);
    }

    /**
     * The value for the base-unit column (kg/L DECIMAL(20,3), pieces DECIMAL(20,0)).
     */
    public function toStorage(): string
    {
        return $this->base->toScale($this->dimension->storageScale(), RoundingMode::HalfUp)->toString();
    }

    public function plus(self $other): self
    {
        $this->assertDimension($other->dimension);

        return new self($this->base->plus($other->base), $this->dimension);
    }

    public function minus(self $other): self
    {
        $this->assertDimension($other->dimension);

        return new self($this->base->minus($other->base), $this->dimension);
    }

    public function compareTo(self $other): int
    {
        $this->assertDimension($other->dimension);

        return $this->base->compareTo($other->base);
    }

    public function isZero(): bool
    {
        return $this->base->isZero();
    }

    /**
     * @return array{base: string, dimension: string, unit: string}
     */
    public function jsonSerialize(): array
    {
        return ['base' => $this->toStorage(), 'dimension' => $this->dimension->value, 'unit' => $this->dimension->baseUnit()->value];
    }

    private function assertDimension(Dimension $dimension): void
    {
        if ($dimension !== $this->dimension) {
            throw DimensionMismatch::between($this->dimension->value, $dimension->value);
        }
    }
}
