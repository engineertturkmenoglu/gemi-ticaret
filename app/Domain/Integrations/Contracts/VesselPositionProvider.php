<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

use App\Domain\Integrations\DTOs\VesselPosition;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Models\Vessel;

/**
 * A source of vessel positions (AIS). It reports what it last saw and when; it never tells this system what a
 * vessel will do, and nothing it says is treated as evidence.
 */
interface VesselPositionProvider
{
    /**
     * @return VesselPosition|null null when the provider knows this vessel but has no recent position
     *
     * @throws IntegrationUnavailable
     */
    public function positionFor(Vessel $vessel): ?VesselPosition;

    public function name(): string;

    public function isConfigured(): bool;
}
