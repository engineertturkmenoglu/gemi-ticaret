<?php

declare(strict_types=1);

namespace App\Domain\Vessel\DTOs;

use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Vessel\Enums\VesselType;

/**
 * Particulars returned by an external vessel data provider. Every field is optional: providers
 * differ, and the application must never depend on any of them being present.
 */
final readonly class VesselParticulars
{
    public function __construct(
        public string $source,
        public ?string $name = null,
        public ?VesselType $type = null,
        public ?string $flagCountryCode = null,
        public ?string $mmsi = null,
        public ?string $callSign = null,
        public ?int $yearBuilt = null,
        public ?Quantity $deadweight = null,
        public ?int $grossTonnage = null,
    ) {}
}
