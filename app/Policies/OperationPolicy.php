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

    /**
     * The close-out report: a reading of the operation as a document, for someone who may export reports.
     */
    public function exportCloseOut(User $user, Operation $operation): bool
    {
        return $user->can(Permission::ReportsExport->value) && $this->view($user, $operation);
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

    /**
     * Reading the deterministic picture of an operation — and asking a model to interpret it.
     */
    public function explain(User $user, Operation $operation): bool
    {
        return $user->can(Permission::AiUse->value) && $this->view($user, $operation);
    }

    /**
     * Asking a model to read a statement of facts and propose its timeline.
     */
    public function proposeSof(User $user, Operation $operation): bool
    {
        return $user->can(Permission::AiUse->value) && $user->can(Permission::SofManage->value);
    }
}
