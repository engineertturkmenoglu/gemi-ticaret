<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Models\CompanyMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * company_id is stamped from TenantContext (BelongsToCompany); create inside
 * TenantContext::runForCompany().
 *
 * @extends Factory<CompanyMembership>
 */
class CompanyMembershipFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'status' => MembershipStatus::Active,
            'joined_at' => now(),
        ];
    }

    public function suspended(): static
    {
        return $this->state(['status' => MembershipStatus::Suspended]);
    }
}
