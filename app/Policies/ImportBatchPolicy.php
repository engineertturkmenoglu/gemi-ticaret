<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\ImportBatch;
use App\Models\Operation;
use App\Models\User;

final class ImportBatchPolicy
{
    public function create(User $user, Operation $operation): bool
    {
        return $user->can(Permission::TripsImport->value) && $user->can('view', $operation);
    }

    public function view(User $user, ImportBatch $batch): bool
    {
        $operation = $batch->loadMissing('operation')->operation;

        return $user->can(Permission::TripsImport->value) && $user->can('view', $operation);
    }
}
