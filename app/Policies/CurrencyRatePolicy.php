<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\CurrencyRate;
use App\Models\User;

final class CurrencyRatePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::FinanceView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::FinanceRatesManage->value);
    }

    public function delete(User $user, CurrencyRate $rate): bool
    {
        return $user->can(Permission::FinanceRatesManage->value) && $rate->isOwnedByCurrentTenant();
    }

    /**
     * Pulling published rates is an integration, not bookkeeping.
     */
    public function sync(User $user): bool
    {
        return $user->can(Permission::IntegrationsManage->value);
    }
}
