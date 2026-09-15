<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Operation;
use App\Models\User;

/**
 * Vessel-level quantity figures. Trip measurements are governed by TransportLegPolicy.
 */
final class MeasurementEventPolicy
{
    public function viewVesselFigures(User $user, Operation $operation): bool
    {
        return $user->can(Permission::OperationsView->value) && $user->can('view', $operation);
    }

    public function recordVesselFigure(User $user, Operation $operation): bool
    {
        return $user->can(Permission::OperationsUpdate->value) && $user->can('view', $operation) && ! $operation->status->isTerminal();
    }
}
