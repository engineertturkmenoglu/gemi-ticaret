<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Identity\Enums\Permission;
use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

final readonly class CompanyPolicy
{
    public function __construct(private TenantContext $tenant) {}

    public function manageSettings(User $user, Company $company): bool
    {
        return $company->id === $this->tenant->companyId()
            && $user->can(Permission::CompanySettingsManage->value);
    }
}
