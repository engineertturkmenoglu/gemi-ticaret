<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Port;
use App\Models\User;

final class PortPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::PortsView->value);
    }

    public function view(User $user, Port $port): bool
    {
        return $user->can(Permission::PortsView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::PortsManage->value);
    }

    /**
     * Global reference ports are maintained by the platform, not by tenants.
     */
    public function update(User $user, Port $port): bool
    {
        return $user->can(Permission::PortsManage->value) && $port->isOwnedByCurrentTenant();
    }
}
