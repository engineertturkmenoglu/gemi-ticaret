<?php

declare(strict_types=1);

namespace App\Http\Controllers\Quantities;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\DischargeReportSource;
use App\Domain\Operation\Services\OperationLogistics;
use App\Domain\Operation\Services\OperationVesselRegistry;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reconciliation\Exceptions\InvalidVesselFigure;
use App\Http\Controllers\Controller;
use App\Http\Requests\Quantities\VesselFigureRequest;
use App\Models\Counterparty;
use App\Models\DischargeReport;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class VesselFigureController extends Controller
{
    public function index(Operation $operation, OperationVesselRegistry $vessels, OperationLogistics $logistics): View
    {
        Gate::authorize('viewVesselFigures', [MeasurementEvent::class, $operation]);
        $operation->loadMissing(['commodity', 'loadPort', 'dischargePort', 'vessel']);

        $figures = $operation->measurements()
            ->whereNull('transport_leg_id')
            ->whereIn('point', [MeasurementPoint::Origin, MeasurementPoint::DraftSurvey, MeasurementPoint::ShipFigure, MeasurementPoint::PieceCount])
            ->with(['surveyor:id,ulid,name', 'sourceDocument:id,ulid,title', 'recordedBy:id,name', 'operationVessel.vessel:id,ulid,name'])
            ->orderBy('measured_at')->orderBy('id')
            ->get();

        $byKind = [];
        $kinds = VesselFigureKind::relevantFor($operation->commodity);
        foreach ($kinds as $kind) {
            $byKind[$kind->value] = $figures->filter(fn (MeasurementEvent $m) => VesselFigureKind::fromMeasurement($m->point, $m->method, $m->port_side) === $kind)->values();
        }

        return view('quantities.index', [
            'operation' => $operation,
            'byKind' => $byKind,
            'kinds' => $kinds,
            'units' => array_merge(...array_map(fn ($d) => UnitOfMeasure::options($d), $operation->commodity->measuredDimensions())),
            'surveyors' => Counterparty::query()->active()->ofType(CounterpartyType::Surveyor)->orderBy('name')->limit(200)->pluck('name', 'ulid')->all(),
            'documents' => $operation->documents()->latest('id')->limit(100)->pluck('title', 'ulid')->all(),
            // Each ship's papers are her own: a figure names the vessel once an operation carries several.
            'vessels' => $vessels->options($operation),
            // The port's discharge reports, newest first, with what each added since the one before it.
            'reports' => DischargeReport::query()->where('operation_id', $operation->id)
                ->with(['recordedBy:id,name', 'sourceDocument:id,ulid,title', 'operationVessel.vessel:id,name'])
                ->orderByDesc('reported_at')->orderByDesc('id')->limit(200)->get(),
            'reportSources' => DischargeReportSource::options(),
            'reportUnits' => UnitOfMeasure::options($operation->commodity->primary_measure->dimension()),
            'logistics' => $logistics->for($operation),
        ]);
    }

    public function store(VesselFigureRequest $request, Operation $operation, RecordVesselFigure $record): RedirectResponse
    {
        try {
            $record($this->actor($request), $operation, $request->toData());
        } catch (InvalidVesselFigure $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('operations.quantities.index', $operation)->with('status', __('quantities.flash.recorded'));
    }

    public function correct(VesselFigureRequest $request, MeasurementEvent $measurement, RecordVesselFigure $record): RedirectResponse
    {
        $operation = $request->operation();

        try {
            $record($this->actor($request), $operation, $request->toData(), $measurement, (string) $request->input('reason'));
        } catch (InvalidVesselFigure $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('operations.quantities.index', $operation)->with('status', __('quantities.flash.corrected'));
    }

    private function actor(VesselFigureRequest $request): User
    {
        /** @var User */
        return $request->user();
    }
}
