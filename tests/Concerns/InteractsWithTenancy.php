<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

trait InteractsWithTenancy
{
    protected function tenant(): TenantContext
    {
        return app(TenantContext::class);
    }

    protected function addMember(Company $company, ?User $user = null, MembershipStatus $status = MembershipStatus::Active): User
    {
        $user ??= User::factory()->create();

        $this->tenant()->runForCompany($company, fn () => CompanyMembership::factory()
            ->for($user)
            ->create(['status' => $status]));

        return $user;
    }

    /**
     * Grants roles to a user for one company only (Spatie team = tenant).
     */
    protected function grantRoles(Company $company, User $user, SystemRole|Role ...$roles): User
    {
        $this->tenant()->runForCompany($company, function () use ($user, $roles): void {
            $user->unsetRelation('roles')->unsetRelation('permissions');
            $user->assignRole(array_map(static fn (SystemRole|Role $r) => $r instanceof SystemRole ? $r->value : $r, $roles));
        });

        return $user;
    }

    protected function memberWithRole(Company $company, SystemRole|Role ...$roles): User
    {
        return $this->grantRoles($company, $this->addMember($company), ...$roles);
    }

    /**
     * @return array{0: Company, 1: User}
     */
    protected function companyWithMember(): array
    {
        $company = Company::factory()->create();

        return [$company, $this->addMember($company)];
    }
}
