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

    /**
     * The claim pack: its cover and the stored documents behind it, each still subject to its own document policy.
     */
    public function exportPack(User $user, CaseFile $case): bool
    {
        return $user->can(Permission::ReportsExport->value) && $this->view($user, $case);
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
