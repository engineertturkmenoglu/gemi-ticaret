<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Operation;
use App\Models\User;

final class ReconciliationRunPolicy
{
    public function view(User $user, Operation $operation): bool
    {
        return $user->can(Permission::ReconciliationView->value) && $user->can('view', $operation);
    }

    public function run(User $user, Operation $operation): bool
    {
        return $user->can(Permission::ReconciliationRun->value) && $user->can('view', $operation);
    }
}
