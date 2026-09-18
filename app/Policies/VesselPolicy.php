<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\User;
use App\Models\Vessel;

final class VesselPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::VesselsView->value);
    }

    public function view(User $user, Vessel $vessel): bool
    {
        return $user->can(Permission::VesselsView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::VesselsManage->value);
    }

    public function update(User $user, Vessel $vessel): bool
    {
        return $user->can(Permission::VesselsManage->value);
    }

    /**
     * Screening reaches a third-party list, so it needs the integrations right rather than ordinary edit rights.
     */
    public function screen(User $user, Vessel $subject): bool
    {
        return $user->can(Permission::IntegrationsManage->value);
    }
}
