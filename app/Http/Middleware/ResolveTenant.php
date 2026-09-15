<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Localization\Services\LocaleResolver;
use App\Models\User;
use App\Support\Tenancy\CurrentCompanyResolver;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the tenant for authenticated requests. Must run before SubstituteBindings so that
 * route-model binding is already tenant-scoped (registered in bootstrap/app.php priority list).
 */
final class ResolveTenant
{
    public const string SESSION_KEY = 'tenant.company_id';

    public function __construct(
        private readonly TenantContext $context,
        private readonly CurrentCompanyResolver $resolver,
        private readonly LocaleResolver $locales,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->context->clear();

        $user = $request->user();

        if (! $user instanceof User) {
            return $next($request);
        }

        $company = $this->resolver->resolve($user, $request->session()->get(self::SESSION_KEY));

        if ($company === null) {
            $request->session()->forget(self::SESSION_KEY);

            return $request->expectsJson()
                ? response()->json(['message' => __('tenancy.no_access.title')], Response::HTTP_FORBIDDEN)
                : redirect()->route('tenancy.no-access');
        }

        $request->session()->put(self::SESSION_KEY, $company->getKey());

        if ($user->current_company_id !== $company->getKey()) {
            $user->forceFill(['current_company_id' => $company->getKey()])->saveQuietly();
        }

        $this->context->set($company);
        // Spatie caches role/permission relations on the model instance; never let a relation
        // loaded under another tenant leak into this request's permission checks.
        $user->unsetRelation('roles')->unsetRelation('permissions');

        // The company default locale can only apply once the tenant is known.
        $this->locales->apply($request);

        return $next($request);
    }
}
