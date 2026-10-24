<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Operation;
use App\Models\User;

final class LaytimeCalculationPolicy
{
    public function view(User $user, Operation $operation): bool
    {
        return $user->can(Permission::LaytimeView->value) && $user->can('view', $operation);
    }

    /**
     * The laytime statement sent to the counterparty: the same calculation the screen shows, as a document.
     */
    public function exportStatement(User $user, Operation $operation): bool
    {
        return $user->can(Permission::ReportsExport->value) && $this->view($user, $operation);
    }

    public function calculate(User $user, Operation $operation): bool
    {
        return $user->can(Permission::LaytimeCalculate->value) && $user->can('view', $operation);
    }

    public function override(User $user, Operation $operation): bool
    {
        return $user->can(Permission::LaytimeOverride->value) && $user->can('view', $operation);
    }
}
