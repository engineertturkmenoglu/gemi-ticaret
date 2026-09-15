<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Domain\Localization\Services\SupportedLocales;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Tenancy\Actions\UpdateCompanySettings;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\CompanySettingsRequest;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use DateTimeZone;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\Intl\Countries;
use Symfony\Component\Intl\Currencies;

final class CompanySettingsController extends Controller
{
    public function edit(TenantContext $tenant, SupportedLocales $locales): View
    {
        $company = $tenant->requireCompany();
        Gate::authorize('manageSettings', $company);

        $locale = app()->getLocale();

        /** @var array<string, string> $currencies */
        $currencies = DB::table('currencies')->where('is_active', true)->orderBy('code')->pluck('name', 'code')
            ->map(static fn (string $name, string $code): string => $code.' — '.(Currencies::exists($code) ? Currencies::getName($code, $locale) : $name))
            ->all();

        return view('settings.company.edit', [
            'company' => $company,
            'countries' => Countries::getNames($locale),
            'locales' => $locales->options(),
            'timezones' => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()),
            'currencies' => $currencies,
            'massUnits' => UnitOfMeasure::options(Dimension::Mass),
            'volumeUnits' => UnitOfMeasure::options(Dimension::Volume),
        ]);
    }

    public function update(CompanySettingsRequest $request, UpdateCompanySettings $update): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $update($user, $request->toData());

        return redirect()->route('settings.company.edit')->with('status', __('company_settings.saved'));
    }
}
