<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\SofEventType;
use App\Models\User;

final class SofEventTypePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::SofView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::SofManage->value);
    }

    public function update(User $user, SofEventType $type): bool
    {
        return $user->can(Permission::SofManage->value) && $type->isOwnedByCurrentTenant();
    }
}
