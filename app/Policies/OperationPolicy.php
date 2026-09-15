<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Operation;
use App\Models\User;

final class OperationPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::OperationsView->value);
    }

    public function view(User $user, Operation $operation): bool
    {
        return $user->can(Permission::OperationsView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::OperationsCreate->value);
    }

    public function update(User $user, Operation $operation): bool
    {
        return $user->can(Permission::OperationsUpdate->value) && ! $operation->status->isTerminal();
    }

    public function transition(User $user, Operation $operation): bool
    {
        return $user->can(Permission::OperationsTransition->value);
    }
}
