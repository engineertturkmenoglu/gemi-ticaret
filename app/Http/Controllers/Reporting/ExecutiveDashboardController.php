<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reporting;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Intelligence\Exceptions\AiUnavailable;
use App\Domain\Intelligence\Services\AiGateway;
use App\Domain\Intelligence\Services\ExplainPortfolio;
use App\Domain\Intelligence\Services\PortfolioFactPack;
use App\Domain\Reporting\Services\PortfolioReport;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;

/**
 * The portfolio at a glance. The figures are deterministic and always shown; the reading of them is optional
 * and cites them.
 */
final class ExecutiveDashboardController extends Controller
{
    public function show(PortfolioReport $report, PortfolioFactPack $facts, ExplainPortfolio $explain, AiGateway $gateway): View
    {
        Gate::authorize('viewExecutiveDashboard');

        $summary = $report->summary();
        $pack = $facts->for($summary);
        $user = Auth::user();

        return view('reporting.executive', [
            'summary' => $summary,
            'pack' => $pack,
            'interpretation' => $explain->stored($pack, app()->getLocale()),
            'enabled' => $gateway->isEnabled() && $user !== null && $user->can(Permission::AiUse->value),
        ]);
    }

    public function explain(Request $request, PortfolioReport $report, PortfolioFactPack $facts, ExplainPortfolio $explain): RedirectResponse
    {
        Gate::authorize('viewExecutiveDashboard');
        $user = Auth::user();
        abort_unless($user !== null && $user->can(Permission::AiUse->value), 403);

        try {
            $explain->explain($user, $facts->for($report->summary()), app()->getLocale(), useStored: ! $request->boolean('refresh'));
        } catch (AiUnavailable $failure) {
            return back()->withErrors(['ai' => __($failure->reasonKey, ['detail' => (string) $failure->detail])]);
        }

        return back()->with('status', __('ai.explain.flash'));
    }
}
