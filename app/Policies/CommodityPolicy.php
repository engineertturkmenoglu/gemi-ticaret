<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Commodity;
use App\Models\User;

final class CommodityPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::CargoView->value);
    }

    public function view(User $user, Commodity $commodity): bool
    {
        return $user->can(Permission::CargoView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::CargoManage->value);
    }

    /**
     * Global templates are read-only for tenants; their tolerance profiles are still the tenant's own.
     */
    public function update(User $user, Commodity $commodity): bool
    {
        return $user->can(Permission::CargoManage->value) && $commodity->isOwnedByCurrentTenant();
    }

    public function manageTolerances(User $user, Commodity $commodity): bool
    {
        return $user->can(Permission::CargoManage->value);
    }
}
