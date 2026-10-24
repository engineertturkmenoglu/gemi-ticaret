<?php

declare(strict_types=1);

namespace App\Http\Controllers\Quantities;

use App\Domain\Operation\Actions\RecordDischargeReport;
use App\Domain\Operation\Actions\VoidDischargeReport;
use App\Domain\Operation\Exceptions\InvalidDischargeReport;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quantities\DischargeReportRequest;
use App\Models\DischargeReport;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class DischargeReportController extends Controller
{
    public function store(DischargeReportRequest $request, Operation $operation, RecordDischargeReport $record): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $record($actor, $operation, $request->toData());
        } catch (InvalidDischargeReport $e) {
            return back()->withInput()->withErrors(['report_'.$e->field => __($e->translationKey)]);
        }

        return redirect()->route('operations.quantities.index', $operation)->withFragment('discharge-reports')
            ->with('status', __('quantities.reports.flash.recorded'));
    }

    public function void(Request $request, DischargeReport $report, VoidDischargeReport $void): RedirectResponse
    {
        $operation = $report->loadMissing('operation')->operation;
        Gate::authorize('recordVesselFigure', [MeasurementEvent::class, $operation]);
        $input = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:2000']]);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $void($actor, $report, $input['reason']);
        } catch (InvalidDischargeReport $e) {
            return back()->withErrors(['report_'.$e->field => __($e->translationKey)]);
        }

        return redirect()->route('operations.quantities.index', $operation)->withFragment('discharge-reports')
            ->with('status', __('quantities.reports.flash.voided'));
    }
}
