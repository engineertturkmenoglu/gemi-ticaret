<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

final readonly class RolePolicy
{
    public function __construct(private TenantContext $tenant) {}

    public function viewAny(User $user): bool
    {
        return $user->can(Permission::RolesView->value);
    }

    public function view(User $user, Role $role): bool
    {
        return $user->can(Permission::RolesView->value) && $this->visible($role);
    }

    public function create(User $user): bool
    {
        return $user->can(Permission::RolesManage->value);
    }

    public function update(User $user, Role $role): bool
    {
        return $user->can(Permission::RolesManage->value) && $role->isEditableBy($this->tenant->requireCompany());
    }

    public function delete(User $user, Role $role): bool
    {
        return $this->update($user, $role);
    }

    private function visible(Role $role): bool
    {
        return $role->company_id === null || $role->company_id === $this->tenant->companyId();
    }
}
