<?php

declare(strict_types=1);

namespace App\Domain\Measurement\Enums;

/**
 * Physical dimensions with their internal base unit and storage scale (ADR-011).
 */
enum Dimension: string
{
    case Mass = 'mass';
    case Volume = 'volume';
    case Count = 'count';

    public function baseUnit(): UnitOfMeasure
    {
        return match ($this) {
            self::Mass => UnitOfMeasure::Kilogram,
            self::Volume => UnitOfMeasure::Litre,
            self::Count => UnitOfMeasure::Piece,
        };
    }

    /**
     * Decimal places of the base-unit column: kg and L to 3 places (g / mL), pieces whole.
     *
     * @return non-negative-int
     */
    public function storageScale(): int
    {
        return match ($this) {
            self::Mass, self::Volume => 3,
            self::Count => 0,
        };
    }

    public function label(): string
    {
        return __('units.dimensions.'.$this->value);
    }
}
