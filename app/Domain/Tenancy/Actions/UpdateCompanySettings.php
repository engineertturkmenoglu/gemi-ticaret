<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Tenancy\DTOs\CompanySettingsData;
use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;
use InvalidArgumentException;

/**
 * Regional settings of the current tenant. Only the company resolved server-side can be changed.
 * Changing display units or reporting currency never rewrites stored figures (they are kept in
 * base units / original currency).
 */
final readonly class UpdateCompanySettings
{
    public function __construct(
        private ConnectionInterface $db,
        private TenantContext $tenant,
        private AuditLogger $audit,
    ) {}

    public function __invoke(User $actor, CompanySettingsData $data): Company
    {
        if ($data->massUnit->dimension() !== Dimension::Mass || $data->volumeUnit->dimension() !== Dimension::Volume) {
            throw new InvalidArgumentException('Mass and volume display units must match their dimension.');
        }

        $company = $this->tenant->requireCompany();

        return $this->db->transaction(function () use ($actor, $data, $company): Company {
            $company->fill([
                'name' => $data->name,
                'country_code' => $data->countryCode,
                'default_locale' => $data->defaultLocale,
                'default_timezone' => $data->defaultTimezone,
                'reporting_currency' => $data->reportingCurrency,
                'mass_unit' => $data->massUnit,
                'volume_unit' => $data->volumeUnit,
            ]);

            $changes = array_keys($company->getDirty());

            if ($changes === []) {
                return $company;
            }

            $old = [];
            $new = [];
            foreach ($changes as $attribute) {
                $old[$attribute] = $this->scalar($company->getOriginal($attribute));
                $new[$attribute] = $this->scalar($company->getAttribute($attribute));
            }

            Company::withoutGenericAudit(fn () => $company->save());
            $this->audit->record(AuditEvent::CompanySettingsUpdated, $company, $old, $new, company: $company, actor: $actor);

            return $company;
        });
    }

    private function scalar(mixed $value): mixed
    {
        return $value instanceof \BackedEnum ? $value->value : $value;
    }
}
