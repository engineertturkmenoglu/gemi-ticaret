<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Driver;
use App\Models\User;

final class DriverPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::LogisticsView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::LogisticsManage->value);
    }

    public function update(User $user, Driver $driver): bool
    {
        return $user->can(Permission::LogisticsManage->value) && ! $driver->isAnonymized();
    }
}
