<?php

declare(strict_types=1);

namespace App\Domain\Localization\Services;

use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

/**
 * Locale precedence: user preference → current company default → guest session choice →
 * Accept-Language → fallback (docs/architecture.md §11).
 */
final readonly class LocaleResolver
{
    public const string SESSION_KEY = 'guest.locale';

    public function __construct(
        private SupportedLocales $locales,
        private TenantContext $tenant,
    ) {}

    /**
     * Resolves and activates the locale for the request (framework translator + Carbon).
     */
    public function apply(Request $request): string
    {
        $locale = $this->resolve($request);

        app()->setLocale($locale);
        Carbon::setLocale($locale);
        CarbonImmutable::setLocale($locale);

        return $locale;
    }

    public function resolve(Request $request): string
    {
        $user = $request->user();

        $candidates = [
            $user instanceof User ? $user->locale : null,
            $this->tenant->company()?->default_locale,
            $request->hasSession() ? $request->session()->get(self::SESSION_KEY) : null,
            $request->getPreferredLanguage($this->locales->codes()),
        ];

        foreach ($candidates as $candidate) {
            if (is_string($candidate) && $this->locales->isSupported($candidate)) {
                return $candidate;
            }
        }

        return $this->locales->fallback();
    }
}
