<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Document\Contracts\HasDocuments;
use App\Domain\Identity\Enums\Permission;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Document access = document permission AND access to the record it is attached to.
 */
final class DocumentPolicy
{
    public function create(User $user, HasDocuments&Model $parent): bool
    {
        return $user->can(Permission::DocumentsUpload->value) && $user->can('view', $parent);
    }

    public function view(User $user, Document $document): bool
    {
        return $user->can(Permission::DocumentsView->value) && $this->canSeeParent($user, $document);
    }

    public function delete(User $user, Document $document): bool
    {
        return $user->can(Permission::DocumentsDelete->value) && $this->canSeeParent($user, $document);
    }

    private function canSeeParent(User $user, Document $document): bool
    {
        // The parent is loaded through its own tenant-aware scope; a foreign parent is simply absent.
        $parent = $document->loadMissing('documentable')->documentable;

        return $parent instanceof Model && $user->can('view', $parent);
    }
}
