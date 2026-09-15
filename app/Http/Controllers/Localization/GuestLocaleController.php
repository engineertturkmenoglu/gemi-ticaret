<?php

declare(strict_types=1);

namespace App\Http\Controllers\Localization;

use App\Domain\Localization\Services\LocaleResolver;
use App\Domain\Localization\Services\SupportedLocales;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class GuestLocaleController extends Controller
{
    public function __invoke(Request $request, string $locale, SupportedLocales $locales): RedirectResponse
    {
        abort_unless($locales->isSupported($locale), 404);

        $request->session()->put(LocaleResolver::SESSION_KEY, $locale);

        return back();
    }
}
