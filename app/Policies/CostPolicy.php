<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Cost;
use App\Models\Operation;
use App\Models\User;

final class CostPolicy
{
    public function view(User $user, Operation $operation): bool
    {
        return $user->can(Permission::FinanceView->value) && $user->can('view', $operation);
    }

    public function manage(User $user, Operation $operation): bool
    {
        return $user->can(Permission::CostsManage->value) && $user->can('view', $operation);
    }

    public function delete(User $user, Cost $cost): bool
    {
        return $user->can(Permission::CostsManage->value) && $user->can('view', $cost->loadMissing('operation')->operation);
    }
}
