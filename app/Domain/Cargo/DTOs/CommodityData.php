<?php

declare(strict_types=1);

namespace App\Domain\Cargo\DTOs;

use App\Domain\Cargo\Enums\CargoType;
use App\Domain\Cargo\Enums\PrimaryMeasure;
use App\Domain\Measurement\Enums\UnitOfMeasure;

final readonly class CommodityData
{
    /**
     * @param  list<PrimaryMeasure>  $secondaryMeasures
     */
    public function __construct(
        public string $name,
        public CargoType $cargoType,
        public PrimaryMeasure $primaryMeasure,
        public UnitOfMeasure $defaultUnit,
        public array $secondaryMeasures = [],
        public bool $qualityTracked = false,
        public bool $moistureGoverned = false,
        public ?string $hsCode = null,
        public ?string $notes = null,
    ) {}
}
