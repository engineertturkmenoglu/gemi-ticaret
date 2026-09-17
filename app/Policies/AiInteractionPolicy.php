<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\AiInteraction;
use App\Models\User;

/**
 * Who may see what AI has been used for, and who may spend on it.
 */
final class AiInteractionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::CompanySettingsManage->value) || $user->can(Permission::AiUse->value);
    }

    public function view(User $user, AiInteraction $interaction): bool
    {
        return $this->viewAny($user);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::CompanySettingsManage->value);
    }
}
