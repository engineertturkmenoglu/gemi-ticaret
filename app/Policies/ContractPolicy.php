<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Contract;
use App\Models\User;

final class ContractPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::ContractsView->value);
    }

    public function view(User $user, Contract $contract): bool
    {
        return $user->can(Permission::ContractsView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::ContractsManage->value);
    }

    public function update(User $user, Contract $contract): bool
    {
        return $user->can(Permission::ContractsManage->value);
    }

    public function link(User $user, Contract $contract): bool
    {
        return $user->can(Permission::ContractsManage->value) && $user->can(Permission::OperationsView->value);
    }

    /**
     * Asking a model to read a document and propose terms — proposing changes nothing by itself.
     */
    public function propose(User $user, Contract $contract): bool
    {
        return $user->can(Permission::AiUse->value) && $user->can(Permission::ContractsManage->value);
    }
}
