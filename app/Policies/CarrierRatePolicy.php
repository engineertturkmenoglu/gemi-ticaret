<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\CarrierRate;
use App\Models\User;

final class CarrierRatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::FinanceView->value) || $user->can(Permission::CostsManage->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::CostsManage->value);
    }

    public function delete(User $user, CarrierRate $rate): bool
    {
        return $user->can(Permission::CostsManage->value);
    }
}
