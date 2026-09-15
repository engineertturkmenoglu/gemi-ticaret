<?php

declare(strict_types=1);

namespace App\Domain\Vessel\Contracts;

use App\Domain\Vessel\DTOs\VesselParticulars;
use App\Domain\Vessel\ValueObjects\ImoNumber;

/**
 * External source of vessel particulars (AIS/registry providers, Phase 8). The product works with
 * the null implementation; features that need a provider check isAvailable() and hide otherwise.
 */
interface VesselDataProviderInterface
{
    public function isAvailable(): bool;

    public function lookupByImo(ImoNumber $imo): ?VesselParticulars;
}
