<?php

declare(strict_types=1);

namespace App\Http\Requests\Settings;

use App\Domain\Localization\Services\SupportedLocales;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Tenancy\DTOs\CompanySettingsData;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Symfony\Component\Intl\Countries;

final class CompanySettingsRequest extends FormRequest
{
    public function authorize(TenantContext $tenant): bool
    {
        return (bool) $this->user()?->can('manageSettings', $tenant->requireCompany());
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(SupportedLocales $locales): array
    {
        $unitValues = static fn (Dimension $d): array => array_map(static fn (UnitOfMeasure $u): string => $u->value, UnitOfMeasure::forDimension($d));

        return [
            'name' => ['required', 'string', 'max:150'],
            'country_code' => ['nullable', 'string', Rule::in(Countries::getCountryCodes())],
            'default_locale' => ['required', 'string', Rule::in($locales->codes())],
            'default_timezone' => ['required', 'string', 'timezone:all'],
            'reporting_currency' => ['required', 'string', 'size:3', Rule::exists('currencies', 'code')->where('is_active', true)],
            'mass_unit' => ['required', 'string', Rule::in($unitValues(Dimension::Mass))],
            'volume_unit' => ['required', 'string', Rule::in($unitValues(Dimension::Volume))],
        ];
    }

    public function toData(): CompanySettingsData
    {
        return new CompanySettingsData(
            name: $this->string('name')->squish()->toString(),
            countryCode: $this->filled('country_code') ? $this->string('country_code')->toString() : null,
            defaultLocale: $this->string('default_locale')->toString(),
            defaultTimezone: $this->string('default_timezone')->toString(),
            reportingCurrency: $this->string('reporting_currency')->toString(),
            massUnit: UnitOfMeasure::from($this->string('mass_unit')->toString()),
            volumeUnit: UnitOfMeasure::from($this->string('volume_unit')->toString()),
        );
    }
}
