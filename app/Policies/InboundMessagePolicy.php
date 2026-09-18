<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\InboundMessage;
use App\Models\User;

/**
 * Filing what arrived by e-mail is document work, not integration administration: whoever may upload a document
 * may file one that arrived by post.
 */
final class InboundMessagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can(Permission::DocumentsView->value);
    }

    public function file(User $user, InboundMessage $message): bool
    {
        return $user->can(Permission::DocumentsUpload->value);
    }
}
