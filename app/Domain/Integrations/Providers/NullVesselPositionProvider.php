<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Providers;

use App\Domain\Integrations\Contracts\VesselPositionProvider;
use App\Domain\Integrations\DTOs\VesselPosition;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Models\Vessel;

/**
 * The default: no position provider. Every screen that would show a position says it has none, which is the
 * truth, rather than showing a stale one or an empty map.
 */
final class NullVesselPositionProvider implements VesselPositionProvider
{
    public function positionFor(Vessel $vessel): ?VesselPosition
    {
        throw IntegrationUnavailable::notConfigured($this->name());
    }

    public function name(): string
    {
        return 'none';
    }

    public function isConfigured(): bool
    {
        return false;
    }
}
