<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Models\Company;
use App\Models\CompanyMembership;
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
     * @return array{0: Company, 1: User}
     */
    protected function companyWithMember(): array
    {
        $company = Company::factory()->create();

        return [$company, $this->addMember($company)];
    }
}
