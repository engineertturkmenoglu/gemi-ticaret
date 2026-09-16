<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Invoice;
use App\Models\Operation;
use App\Models\User;

final class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::FinanceView->value);
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $user->can(Permission::FinanceView->value) && $user->can('view', $invoice->loadMissing('operation')->operation);
    }

    public function create(User $user, Operation $operation): bool
    {
        return $user->can(Permission::InvoicesManage->value) && $user->can('view', $operation);
    }

    public function manage(User $user, Invoice $invoice): bool
    {
        return $user->can(Permission::InvoicesManage->value) && $user->can('view', $invoice->loadMissing('operation')->operation);
    }

    public function approve(User $user, Invoice $invoice): bool
    {
        return $user->can(Permission::InvoicesApprove->value) && $user->can('view', $invoice->loadMissing('operation')->operation);
    }
}
