<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Membership\Services\MembershipAuthority;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

final readonly class CompanyMembershipPolicy
{
    public function __construct(
        private TenantContext $tenant,
        private MembershipAuthority $authority,
    ) {}

    public function viewAny(User $user): bool
    {
        return $user->can(Permission::UsersView->value);
    }

    public function invite(User $user): bool
    {
        return $user->can(Permission::UsersInvite->value);
    }

    public function update(User $user, CompanyMembership $membership): bool
    {
        return $user->can(Permission::UsersManage->value)
            && $membership->company_id === $this->tenant->companyId()
            && $this->authority->canManage($user, $membership->loadMissing('user')->user, $this->tenant->requireCompany());
    }
}
