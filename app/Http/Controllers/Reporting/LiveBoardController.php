<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reporting;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Reporting\Services\LiveBoardReport;
use App\Domain\Reporting\Services\PortfolioReport;
use App\Http\Controllers\Controller;
use App\Models\Operation;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class LiveBoardController extends Controller
{
    public function show(Request $request, LiveBoardReport $board, PortfolioReport $portfolio): View
    {
        Gate::authorize('viewAny', Operation::class);

        /** @var User $user */
        $user = $request->user();
        $canSeeMoney = $user->can(Permission::FinanceView->value);

        return view('reporting.live', [
            ...$board->build(),
            // Demurrage converted to the reporting currency, as on the executive view — only for a reader who may see money.
            'portfolio' => $canSeeMoney ? $portfolio->summary() : null,
            'canSeeMoney' => $canSeeMoney,
            'canSeeExceptions' => $user->can(Permission::ReconciliationView->value),
            'canSeeContracts' => $user->can(Permission::ContractsView->value),
        ]);
    }
}
