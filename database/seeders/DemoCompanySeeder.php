<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Domain\Identity\Actions\RegisterCompany;
use App\Domain\Identity\DTOs\CompanyRegistrationData;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Tenancy\Actions\UpdateCompanySettings;
use App\Domain\Tenancy\DTOs\CompanySettingsData;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Demo tenant "Atlas Commodities" (docs/roadmap.md, demo seed target). Grows with every phase.
 * All demo accounts use the password "password".
 */
class DemoCompanySeeder extends Seeder
{
    public const string PASSWORD = 'password';

    public function run(RegisterCompany $registerCompany, UpdateCompanySettings $updateSettings, TenantContext $tenant): void
    {
        $owner = $registerCompany(new CompanyRegistrationData(
            name: 'Deniz Aksoy',
            email: 'owner@atlas-commodities.test',
            password: self::PASSWORD,
            companyName: 'Atlas Commodities',
            locale: 'en',
            timezone: 'Europe/Istanbul',
        ));
        $owner->forceFill(['email_verified_at' => now()])->save();

        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();

        $tenant->runForCompany($atlas, fn () => $updateSettings($owner, new CompanySettingsData(
            name: 'Atlas Commodities',
            countryCode: 'TR',
            defaultLocale: 'en',
            defaultTimezone: 'Europe/Istanbul',
            reportingCurrency: 'USD',
            massUnit: UnitOfMeasure::MetricTonne,
            volumeUnit: UnitOfMeasure::CubicMetre,
        )));

        $team = [
            [SystemRole::Administrator, 'Selin Yıldız', 'admin'],
            [SystemRole::OperationsManager, 'Marco Rossi', 'operations'],
            [SystemRole::CommercialManager, 'Elif Kaya', 'commercial'],
            [SystemRole::PortOperator, 'Burak Demir', 'port'],
            [SystemRole::LogisticsCoordinator, 'Ayşe Çelik', 'logistics'],
            [SystemRole::FieldOperator, 'Emre Şahin', 'field'],
            [SystemRole::FinanceManager, 'Zeynep Arslan', 'finance'],
            [SystemRole::Executive, 'Hakan Öztürk', 'executive'],
            [SystemRole::Auditor, 'Laura Bianchi', 'auditor'],
        ];

        $tenant->runForCompany($atlas, function () use ($team): void {
            foreach ($team as [$role, $name, $mailbox]) {
                $user = User::query()->create([
                    'name' => $name,
                    'email' => "{$mailbox}@atlas-commodities.test",
                    'password' => Hash::make(self::PASSWORD),
                ]);
                $user->forceFill(['email_verified_at' => now()])->save();

                CompanyMembership::query()->create([
                    'user_id' => $user->id,
                    'status' => MembershipStatus::Active,
                    'joined_at' => now(),
                ]);

                $user->assignRole($role->value);
            }
        });
    }
}
