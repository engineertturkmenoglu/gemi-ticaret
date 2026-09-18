<?php

declare(strict_types=1);

namespace App\Domain\Integrations\DTOs;

use Carbon\CarbonImmutable;

/**
 * Where a third party last saw a vessel. `reportedAt` is the provider's own timestamp, not ours: a position is
 * only as good as its age, so the age travels with it everywhere it is shown.
 *
 * Coordinates are floats in memory because that is what a provider sends and what a map needs; they are stored
 * as DECIMAL like every other number in this database, and no laytime, quantity or money figure is ever derived
 * from them (ADR-060).
 */
final readonly class VesselPosition
{
    public function __construct(
        public float $latitude,
        public float $longitude,
        public CarbonImmutable $reportedAt,
        public ?float $speedKnots = null,
        public ?float $courseDegrees = null,
        public ?string $destination = null,
        public ?CarbonImmutable $eta = null,
        public ?string $navigationalStatus = null,
    ) {}

    public function isPlausible(): bool
    {
        return $this->latitude >= -90.0 && $this->latitude <= 90.0
            && $this->longitude >= -180.0 && $this->longitude <= 180.0
            && ! ($this->latitude === 0.0 && $this->longitude === 0.0);
    }
}
