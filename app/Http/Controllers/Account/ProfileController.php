<?php

declare(strict_types=1);

namespace App\Http\Controllers\Account;

use App\Domain\Localization\Services\SupportedLocales;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use DateTimeZone;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Laravel\Fortify\Fortify;

final class ProfileController extends Controller
{
    public function __invoke(Request $request, SupportedLocales $locales, TenantContext $tenant): View
    {
        /** @var User $user */
        $user = $request->user();
        $company = $tenant->requireCompany();
        $status = $request->session()->get('status');

        return view('account.profile', [
            'user' => $user,
            'company' => $company,
            'localeOptions' => $locales->options(),
            'timezoneOptions' => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()),
            'twoFactorPending' => $user->two_factor_secret !== null && $user->two_factor_confirmed_at === null,
            'showRecoveryCodes' => $user->hasConfirmedTwoFactor()
                && in_array($status, [Fortify::TWO_FACTOR_AUTHENTICATION_CONFIRMED, Fortify::RECOVERY_CODES_GENERATED], true),
        ]);
    }
}
