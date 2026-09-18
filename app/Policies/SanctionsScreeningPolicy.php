<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\SanctionsScreening;
use App\Models\User;

/**
 * Clearing a hit is a compliance decision, not an administrative tidy-up: it needs the same right as running
 * the screening in the first place.
 */
final class SanctionsScreeningPolicy
{
    public function clear(User $user, SanctionsScreening $screening): bool
    {
        return $user->can(Permission::IntegrationsManage->value);
    }
}
