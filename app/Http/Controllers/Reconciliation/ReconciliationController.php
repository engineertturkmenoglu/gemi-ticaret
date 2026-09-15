<?php

declare(strict_types=1);

namespace App\Http\Controllers\Reconciliation;

use App\Domain\Reconciliation\Actions\RunReconciliation;
use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotAvailable;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotPossible;
use App\Domain\Reconciliation\Services\ReconciliationEngine;
use App\Domain\Reconciliation\Strategies\BulkWeight\LegVarianceReport;
use App\Http\Controllers\Controller;
use App\Models\Operation;
use App\Models\ReconciliationRun;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class ReconciliationController extends Controller
{
    public function show(Operation $operation, ReconciliationEngine $engine, LegVarianceReport $legs): View
    {
        Gate::authorize('view', [ReconciliationRun::class, $operation]);
        $operation->loadMissing(['commodity', 'vessel', 'loadPort', 'dischargePort']);

        $result = null;
        $missing = [];
        $unavailable = null;
        try {
            $result = $engine->reconcile($operation);
        } catch (ReconciliationNotPossible $e) {
            $missing = $e->missing;
        } catch (ReconciliationNotAvailable $e) {
            $unavailable = $e->strategy;
        }

        $runs = ReconciliationRun::query()->where('operation_id', $operation->id)->with('runBy:id,name')->latest('id')->limit(10)->get();

        return view('reconciliation.show', [
            'operation' => $operation,
            'result' => $result,
            'missing' => $missing,
            'unavailable' => $unavailable,
            'runs' => $runs,
            'stale' => $result !== null && $runs->isNotEmpty() && $runs->first()->input_hash !== $result->inputHash,
            'legRows' => $engine->strategyFor($operation) === ReconciliationStrategyKey::BulkWeight && $result !== null ? $legs->worst($operation) : [],
        ]);
    }

    public function run(Request $request, Operation $operation, RunReconciliation $run): RedirectResponse
    {
        Gate::authorize('run', [ReconciliationRun::class, $operation]);

        /** @var User $actor */
        $actor = $request->user();

        try {
            ['created' => $created] = $run($actor, $operation);
        } catch (ReconciliationNotPossible|ReconciliationNotAvailable) {
            return back()->withErrors(['reconciliation' => __('reconciliation.errors.not_possible')]);
        }

        return redirect()->route('operations.reconciliation.show', $operation)
            ->with('status', __($created ? 'reconciliation.flash.saved' : 'reconciliation.flash.unchanged'));
    }
}
