<?php

declare(strict_types=1);

namespace App\Http\Controllers\Intelligence;

use App\Domain\Intelligence\Exceptions\AiUnavailable;
use App\Domain\Intelligence\Services\AiGateway;
use App\Domain\Intelligence\Services\ExplainOperation;
use App\Http\Controllers\Controller;
use App\Models\Operation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * The facts are always shown; the reading of them is optional. With AI switched off this screen is still
 * the fastest way to see where an operation stands, which is the point of keeping the facts deterministic.
 */
final class ExplanationController extends Controller
{
    public function show(Operation $operation, ExplainOperation $explain, AiGateway $gateway): View
    {
        Gate::authorize('view', $operation);
        Gate::authorize('explain', $operation);

        $pack = $explain->pack($operation);
        $locale = app()->getLocale();

        return view('operations.explanation', [
            'operation' => $operation->loadMissing(['vessel', 'commodity']),
            'pack' => $pack,
            'interpretation' => $explain->stored($operation, $pack, $locale),
            'enabled' => $gateway->isEnabled(),
        ]);
    }

    public function store(Request $request, Operation $operation, ExplainOperation $explain): RedirectResponse
    {
        Gate::authorize('view', $operation);
        Gate::authorize('explain', $operation);

        $user = Auth::user();
        abort_unless($user !== null, 403);

        try {
            // "Refresh" asks again for the same facts; anything else reuses the stored answer.
            $explain->explain($user, $operation, app()->getLocale(), useStored: ! $request->boolean('refresh'));
        } catch (AiUnavailable $failure) {
            return back()->withErrors(['ai' => __($failure->reasonKey, ['detail' => (string) $failure->detail])]);
        }

        return back()->with('status', __('ai.explain.flash'));
    }
}
