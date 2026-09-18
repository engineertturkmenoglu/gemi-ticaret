<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Counterparty;
use App\Models\User;

/**
 * Tenant ownership is already enforced by route binding (CompanyScope); policies decide permissions.
 */
final class CounterpartyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::CounterpartiesView->value);
    }

    public function view(User $user, Counterparty $counterparty): bool
    {
        return $user->can(Permission::CounterpartiesView->value);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::CounterpartiesManage->value);
    }

    public function update(User $user, Counterparty $counterparty): bool
    {
        return $user->can(Permission::CounterpartiesManage->value);
    }

    public function export(User $user): bool
    {
        return $user->can(Permission::CounterpartiesView->value) && $user->can(Permission::ReportsExport->value);
    }

    /**
     * Screening reaches a third-party list, so it needs the integrations right rather than ordinary edit rights.
     */
    public function screen(User $user, Counterparty $subject): bool
    {
        return $user->can(Permission::IntegrationsManage->value);
    }
}
