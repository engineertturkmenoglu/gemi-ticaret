<?php

declare(strict_types=1);

namespace App\Domain\Cargo\Actions;

use App\Domain\Cargo\DTOs\CommodityData;
use App\Domain\Cargo\Enums\PrimaryMeasure;
use App\Domain\Cargo\Exceptions\InvalidCargoDefinition;
use App\Models\Commodity;

/**
 * Enforces the commodity-agnostic invariants (SPEC §3.1) independently of HTTP validation.
 */
final class SaveCommodity
{
    public function __invoke(CommodityData $data, ?Commodity $commodity = null): Commodity
    {
        $this->assertValid($data);

        $commodity ??= new Commodity;
        $commodity->fill([
            'name' => $data->name,
            'hs_code' => $data->hsCode,
            'cargo_type' => $data->cargoType,
            'primary_measure' => $data->primaryMeasure,
            'secondary_measures' => array_values(array_unique(array_map(static fn (PrimaryMeasure $m): string => $m->value, $data->secondaryMeasures))),
            'quality_tracked' => $data->qualityTracked,
            'moisture_governed' => $data->moistureGoverned,
            'default_unit' => $data->defaultUnit,
            'notes' => $data->notes,
        ])->save();

        return $commodity;
    }

    public function assertValid(CommodityData $data): void
    {
        if (! in_array($data->primaryMeasure, $data->cargoType->allowedPrimaryMeasures(), true)) {
            throw new InvalidCargoDefinition('primary_measure', 'cargo.errors.measure_not_allowed');
        }

        if ($data->defaultUnit->dimension() !== $data->primaryMeasure->dimension()) {
            throw new InvalidCargoDefinition('default_unit', 'cargo.errors.unit_dimension');
        }

        if (in_array($data->primaryMeasure, $data->secondaryMeasures, true)) {
            throw new InvalidCargoDefinition('secondary_measures', 'cargo.errors.secondary_is_primary');
        }

        if ($data->moistureGoverned && ! $data->cargoType->canBeMoistureGoverned($data->primaryMeasure)) {
            throw new InvalidCargoDefinition('moisture_governed', 'cargo.errors.moisture_not_applicable');
        }
    }
}
