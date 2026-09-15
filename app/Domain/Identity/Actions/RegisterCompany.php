<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Identity\DTOs\CompanyRegistrationData;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Self-serve sign-up: creates the user, their company and the owner membership atomically (ADR-015).
 */
final readonly class RegisterCompany
{
    public function __construct(
        private ConnectionInterface $db,
        private TenantContext $tenant,
        private AuditLogger $audit,
        private Config $config,
    ) {}

    public function __invoke(CompanyRegistrationData $data): User
    {
        return $this->db->transaction(function () use ($data): User {
            $user = User::query()->create([
                'name' => $data->name,
                'email' => Str::lower($data->email),
                'password' => Hash::make($data->password),
                // No personal override: the owner follows the company default until they choose one.
            ]);

            $company = Company::query()->create([
                'name' => $data->companyName,
                'slug' => $this->uniqueSlug($data->companyName),
                'default_locale' => $data->locale,
                'default_timezone' => $data->timezone,
                'reporting_currency' => $this->config->get('cargoflow.company_defaults.reporting_currency'),
                'mass_unit' => $this->config->get('cargoflow.company_defaults.mass_unit'),
                'volume_unit' => $this->config->get('cargoflow.company_defaults.volume_unit'),
            ]);

            $this->tenant->runForCompany($company, function () use ($user, $company): void {
                CompanyMembership::query()->create([
                    'user_id' => $user->id,
                    'status' => MembershipStatus::Active,
                    'joined_at' => now(),
                ]);

                // Spatie's team id is the tenant context, so the role is granted for this company only.
                $user->assignRole(SystemRole::Owner->value);

                $this->audit->record(AuditEvent::CompanyRegistered, $company, new: ['company' => $company->name, 'owner_email' => $user->email], actor: $user);
            });

            $user->forceFill(['current_company_id' => $company->id])->save();

            return $user;
        });
    }

    private function uniqueSlug(string $companyName): string
    {
        $base = Str::slug($companyName) ?: 'company';
        $slug = $base;

        while (Company::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.Str::lower(Str::random(5));
        }

        return $slug;
    }
}
