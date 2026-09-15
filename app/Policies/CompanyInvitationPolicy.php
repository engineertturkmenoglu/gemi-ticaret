<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\CompanyInvitation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

final readonly class CompanyInvitationPolicy
{
    public function __construct(private TenantContext $tenant) {}

    public function create(User $user): bool
    {
        return $user->can(Permission::UsersInvite->value);
    }

    public function delete(User $user, CompanyInvitation $invitation): bool
    {
        return $user->can(Permission::UsersInvite->value) && $invitation->company_id === $this->tenant->companyId();
    }
}
