<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Localization\Services\LocaleResolver;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs in the web group for every request; ResolveTenant re-applies the locale once the company
 * (and therefore its default locale) is known.
 */
final readonly class SetLocale
{
    public function __construct(private LocaleResolver $resolver) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->resolver->apply($request);

        return $next($request);
    }
}
