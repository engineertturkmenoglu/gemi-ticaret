<?php

declare(strict_types=1);

namespace App\Domain\Cargo\Enums;

use App\Domain\Measurement\Enums\Dimension;

/**
 * What reconciliation runs on for a cargo (SPEC §3.1).
 */
enum PrimaryMeasure: string
{
    case Weight = 'weight';
    case Volume = 'volume';
    case Piece = 'piece';
    case Container = 'container';

    public function dimension(): Dimension
    {
        return match ($this) {
            self::Weight => Dimension::Mass,
            self::Volume => Dimension::Volume,
            self::Piece, self::Container => Dimension::Count,
        };
    }

    public function label(): string
    {
        return __('cargo.measures.'.$this->value);
    }
}
