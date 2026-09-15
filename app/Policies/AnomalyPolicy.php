<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Anomaly;
use App\Models\Operation;
use App\Models\User;

final class AnomalyPolicy
{
    public function viewAny(User $user, ?Operation $operation = null): bool
    {
        return $user->can(Permission::ReconciliationView->value) && ($operation === null || $user->can('view', $operation));
    }

    public function triage(User $user, Anomaly $anomaly): bool
    {
        return $user->can(Permission::ReconciliationTriage->value) && $user->can('view', $anomaly->loadMissing('operation')->operation);
    }

    public function detect(User $user, Operation $operation): bool
    {
        return $user->can(Permission::ReconciliationTriage->value) && $user->can('view', $operation);
    }
}
