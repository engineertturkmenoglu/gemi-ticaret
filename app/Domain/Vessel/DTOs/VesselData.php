<?php

declare(strict_types=1);

namespace App\Domain\Vessel\DTOs;

use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Vessel\Enums\VesselType;
use App\Domain\Vessel\ValueObjects\ImoNumber;

final readonly class VesselData
{
    public function __construct(
        public string $name,
        public VesselType $type,
        public ?ImoNumber $imo = null,
        public ?string $flagCountryCode = null,
        public ?string $mmsi = null,
        public ?string $callSign = null,
        public ?int $yearBuilt = null,
        public ?Quantity $deadweight = null,
        public ?int $grossTonnage = null,
        public ?string $notes = null,
    ) {}
}
