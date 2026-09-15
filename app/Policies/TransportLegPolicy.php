<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Operation;
use App\Models\TransportLeg;
use App\Models\User;

final class TransportLegPolicy
{
    public function viewAny(User $user, Operation $operation): bool
    {
        return $user->can(Permission::TripsView->value) && $user->can('view', $operation);
    }

    public function capture(User $user, Operation $operation): bool
    {
        return $user->can(Permission::TripsCapture->value) && $user->can('view', $operation);
    }

    public function captureArrival(User $user, TransportLeg $leg): bool
    {
        return $user->can(Permission::TripsCapture->value);
    }

    public function manage(User $user, TransportLeg $leg): bool
    {
        return $user->can(Permission::TripsManage->value);
    }
}
