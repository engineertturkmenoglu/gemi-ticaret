<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\AiProposal;
use App\Models\User;

/**
 * Reading a proposal needs the right to see what it is about; confirming one needs `ai.confirm` — a separate
 * authority from merely using AI, because confirming is what writes to the record.
 */
final class AiProposalPolicy
{
    public function view(User $user, AiProposal $proposal): bool
    {
        return $user->can(Permission::AiUse->value)
            && ($user->can(Permission::ContractsView->value) || $user->can(Permission::SofView->value));
    }

    public function confirm(User $user, AiProposal $proposal): bool
    {
        return $user->can(Permission::AiConfirm->value) && $user->can(Permission::ContractsManage->value);
    }

    /**
     * Confirming statement-of-facts entries writes to the timeline, so it needs the SOF right as well.
     */
    public function confirmSof(User $user, AiProposal $proposal): bool
    {
        return $user->can(Permission::AiConfirm->value) && $user->can(Permission::SofManage->value);
    }
}
