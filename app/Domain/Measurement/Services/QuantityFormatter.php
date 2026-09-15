<?php

declare(strict_types=1);

namespace App\Domain\Measurement\Services;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Support\Numbers\LocaleDecimalFormatter;
use App\Support\Tenancy\TenantContext;

/**
 * Presents a quantity in the company's preferred unit (or an explicit one) with locale-aware
 * digit grouping. Display only: never feed its output back into calculations.
 */
final readonly class QuantityFormatter
{
    public function __construct(private TenantContext $tenant) {}

    public function preferredUnit(Dimension $dimension): UnitOfMeasure
    {
        $company = $this->tenant->company();

        return match ($dimension) {
            Dimension::Mass => $company !== null ? $company->mass_unit : UnitOfMeasure::MetricTonne,
            Dimension::Volume => $company !== null ? $company->volume_unit : UnitOfMeasure::CubicMetre,
            Dimension::Count => UnitOfMeasure::Piece,
        };
    }

    /**
     * @param  non-negative-int  $scale
     */
    public function format(Quantity $quantity, ?UnitOfMeasure $unit = null, int $scale = 3, ?string $locale = null): string
    {
        $unit ??= $this->preferredUnit($quantity->dimension);
        $scale = $quantity->dimension === Dimension::Count ? 0 : $scale;

        return LocaleDecimalFormatter::number($quantity->in($unit, $scale), $scale, $locale ?? app()->getLocale())
            .' '.$unit->symbol();
    }
}
