<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Operation;
use App\Models\SofEvent;
use App\Models\User;

final class SofEventPolicy
{
    public function viewAny(User $user, Operation $operation): bool
    {
        return $user->can(Permission::SofView->value) && $user->can('view', $operation);
    }

    public function create(User $user, Operation $operation): bool
    {
        return $user->can(Permission::SofManage->value) && $user->can('view', $operation) && ! $operation->status->isTerminal();
    }

    public function update(User $user, SofEvent $event): bool
    {
        return $user->can(Permission::SofManage->value) && ! $event->loadMissing('operation')->operation->status->isTerminal();
    }
}
