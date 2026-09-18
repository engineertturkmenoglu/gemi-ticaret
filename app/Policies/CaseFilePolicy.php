<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\CaseFile;
use App\Models\Operation;
use App\Models\User;

final class CaseFilePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::CasesView->value);
    }

    public function view(User $user, CaseFile $case): bool
    {
        return $user->can(Permission::CasesView->value) && $user->can('view', $case->loadMissing('operation')->operation);
    }

    public function create(User $user, Operation $operation): bool
    {
        return $user->can(Permission::CasesManage->value) && $user->can('view', $operation);
    }

    public function manage(User $user, CaseFile $case): bool
    {
        return $user->can(Permission::CasesManage->value) && $user->can('view', $case->loadMissing('operation')->operation);
    }

    /**
     * Asking a model to draft a claim letter — the letter is sent by a person, as correspondence.
     */
    public function draftLetter(User $user, CaseFile $case): bool
    {
        return $user->can(Permission::AiUse->value) && $this->manage($user, $case);
    }
}
