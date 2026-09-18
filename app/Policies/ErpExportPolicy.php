<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\ErpExport;
use App\Models\User;

/**
 * Seeing what went to accounting is finance work; sending it is an integration.
 */
final class ErpExportPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::FinanceView->value);
    }

    public function view(User $user, ErpExport $export): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::IntegrationsManage->value);
    }
}
