<?php

declare(strict_types=1);

namespace App\Domain\Vessel\Providers;

use App\Domain\Vessel\Contracts\VesselDataProviderInterface;
use App\Domain\Vessel\DTOs\VesselParticulars;
use App\Domain\Vessel\ValueObjects\ImoNumber;

final class NullVesselDataProvider implements VesselDataProviderInterface
{
    public function isAvailable(): bool
    {
        return false;
    }

    public function lookupByImo(ImoNumber $imo): ?VesselParticulars
    {
        return null;
    }
}
