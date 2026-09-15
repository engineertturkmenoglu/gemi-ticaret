<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\TransportAsset;
use App\Models\User;

final class TransportAssetPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::LogisticsView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::LogisticsManage->value);
    }

    public function update(User $user, TransportAsset $asset): bool
    {
        return $user->can(Permission::LogisticsManage->value);
    }
}
