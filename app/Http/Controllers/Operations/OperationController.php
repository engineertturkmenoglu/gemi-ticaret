<?php

declare(strict_types=1);

namespace App\Http\Controllers\Operations;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Logistics\Services\CargoChainReport;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Actions\SaveOperation;
use App\Domain\Operation\Actions\TransitionOperation;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Exceptions\InvalidOperation;
use App\Domain\Operation\Services\OperationAttention;
use App\Domain\Operation\Services\OperationProgressReport;
use App\Domain\Operation\Services\OperationStateMachine;
use App\Domain\Operation\Services\OperationVesselRegistry;
use App\Domain\Sof\Enums\PortSide;
use App\Domain\Sof\Services\PortCallProgress;
use App\Domain\Sof\Services\StatusSuggestion;
use App\Domain\Time\Services\DisplayTime;
use App\Http\Controllers\Controller;
use App\Http\Requests\Operations\OperationRequest;
use App\Models\Commodity;
use App\Models\Counterparty;
use App\Models\Operation;
use App\Models\OperationStatusChange;
use App\Models\Port;
use App\Models\User;
use App\Models\Vessel;
use App\Models\VesselPositionReport;
use App\Support\Export\CsvStream;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class OperationController extends Controller
{
    public function index(Request $request, OperationAttention $attention): View
    {
        Gate::authorize('viewAny', Operation::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(OperationStatus::class)],
            'attention' => ['nullable', 'boolean'],
        ]);

        $query = Operation::query()
            ->with(['vessel:id,name', 'commodity:id,name,primary_measure,cargo_type,default_unit', 'loadPort:id,name,unlocode', 'dischargePort:id,name,unlocode,timezone', 'sofEvents.type'])
            ->when($filters['q'] ?? null, fn ($q, string $term) => $q->where(fn ($w) => $w
                ->where('reference', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->orWhere('title', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->orWhereHas('vessel', fn ($v) => $v->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))))
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status', $status), fn ($q) => ($filters['q'] ?? null) ? $q : $q->open())
            ->when((bool) ($filters['attention'] ?? false), fn ($q) => $attention->scope($q));

        // Soonest ETA first and operations without one last, through the stored sort key a cursor can walk.
        $operations = $query->orderBy('eta_sort')->orderByDesc('id')->cursorPaginate(25)->withQueryString();
        // Counted after the page is cut: a counted subselect cannot be part of a cursor's sort columns.
        EloquentCollection::make($operations->items())->loadCount('operationVessels');

        return view('operations.index', [
            'operations' => $operations,
            'attentionCount' => $attention->scope(Operation::query()->open())->count(),
            'filters' => $filters,
            'statusOptions' => OperationStatus::options(),
            'attention' => $attention,
        ]);
    }

    /**
     * The same list you are looking at, as a spreadsheet — filters and all.
     */
    public function export(Request $request, OperationAttention $attention, CsvStream $csv, DisplayTime $time): StreamedResponse
    {
        Gate::authorize('viewAny', Operation::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(OperationStatus::class)],
            'attention' => ['nullable', 'boolean'],
        ]);

        $query = Operation::query()
            ->with(['vessel:id,name', 'commodity:id,name', 'loadPort:id,unlocode', 'dischargePort:id,unlocode'])
            ->when($filters['q'] ?? null, fn ($q, string $term) => $q->where(fn ($w) => $w
                ->where('reference', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->orWhere('title', 'like', '%'.addcslashes($term, '%_\\').'%')))
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status', $status))
            ->when((bool) ($filters['attention'] ?? false), fn ($q) => $attention->scope($q))
            ->orderByDesc('id');

        return $csv->download('operations-'.now()->format('Y-m-d').'.csv', [
            __('operations.fields.reference'), __('operations.fields.title'), __('operations.fields.status'),
            __('operations.fields.vessel'), __('operations.fields.commodity'), __('operations.fields.load_port'),
            __('operations.fields.discharge_port'), __('operations.fields.bl_quantity'), __('operations.fields.eta_discharge'),
        ], function (callable $write) use ($query, $time): void {
            $query->chunk(200, function ($operations) use ($write, $time): void {
                /** @var Operation $operation */
                foreach ($operations as $operation) {
                    $write([
                        $operation->reference,
                        (string) $operation->title,
                        $operation->status->label(),
                        (string) $operation->vessel?->name,
                        $operation->commodity->name,
                        (string) $operation->loadPort->unlocode,
                        (string) $operation->dischargePort->unlocode,
                        (string) ($operation->bl_quantity_original ?? ''),
                        $operation->eta_discharge !== null ? $time->format($operation->eta_discharge) : '',
                    ]);
                }
            });
        });
    }

    public function create(): View
    {
        Gate::authorize('create', Operation::class);

        return view('operations.form', $this->formData(null));
    }

    public function store(OperationRequest $request, SaveOperation $save): RedirectResponse
    {
        try {
            $operation = $save($this->actor($request), $request->toData());
        } catch (InvalidOperation $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey, $e->replace)]);
        }

        return redirect()->route('operations.show', $operation)->with('status', __('operations.flash.created', ['reference' => $operation->reference]));
    }

    public function show(Operation $operation, OperationStateMachine $machine, OperationAttention $attention, PortCallProgress $progress, StatusSuggestion $suggestion, OperationProgressReport $report, CargoChainReport $chain, OperationVesselRegistry $vessels, DisplayTime $time): View
    {
        Gate::authorize('view', $operation);

        $operation->load([
            'commodity', 'vessel', 'loadPort', 'dischargePort', 'supplier', 'buyer', 'agent',
            'operationVessels.vessel:id,ulid,name',
            'statusChanges' => fn ($q) => $q->with('changedBy:id,name')->orderByDesc('changed_at'),
            'contracts' => fn ($q) => $q->with('counterparty:id,name'),
            'sofEvents.type',
        ]);

        $discharge = $progress->snapshot($operation->sofEvents, PortSide::Discharge);
        $load = $progress->snapshot($operation->sofEvents, PortSide::Load);

        // Every ticket photo is a document, so an operation can hold hundreds: they are walked a page at a
        // time on their own cursor, and reuse this operation instead of loading the parent per document.
        $documents = $operation->documents()->with('uploadedBy:id,name')->latest('id')
            ->cursorPaginate(10, ['*'], 'documents_cursor')->withQueryString()->fragment('documents');
        EloquentCollection::make($documents->items())->each(fn ($document) => $document->setRelation('documentable', $operation));

        return view('operations.show', [
            'operation' => $operation,
            'documents' => $documents,
            'transitions' => $machine->available($operation),
            'attentionReasons' => $attention->reasons($operation),
            'dischargeCall' => $discharge,
            'loadCall' => $load,
            'suggestion' => $suggestion->next($operation, $discharge),
            'suggestionEvidence' => $suggestion->evidence($discharge),
            'progress' => $report->for($operation),
            ...$this->lifecycle($operation, $time),
            'chain' => $chain->for($operation),
            ...$this->positions($operation),
            // Ships not already on the operation; a vessel appears on it once.
            'vesselOptions' => Vessel::query()->whereNull('archived_at')
                ->whereNotIn('id', $vessels->all($operation)->pluck('vessel_id')->all())
                ->orderBy('name')->limit(500)->get(['ulid', 'name', 'imo_number'])
                ->mapWithKeys(fn (Vessel $v) => [$v->ulid => $v->name.($v->imo_number !== null ? ' · IMO '.$v->imo_number : '')])->all(),
        ]);
    }

    public function edit(Operation $operation): View
    {
        Gate::authorize('update', $operation);

        return view('operations.form', $this->formData($operation->load(['commodity', 'vessel', 'loadPort', 'dischargePort', 'supplier', 'buyer', 'agent'])));
    }

    public function update(OperationRequest $request, Operation $operation, SaveOperation $save): RedirectResponse
    {
        try {
            $save($this->actor($request), $request->toData(), $operation);
        } catch (InvalidOperation $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey, $e->replace)]);
        }

        return redirect()->route('operations.show', $operation)->with('status', __('operations.flash.updated'));
    }

    public function transition(Request $request, Operation $operation, TransitionOperation $transition): RedirectResponse
    {
        Gate::authorize('transition', $operation);

        $validated = $request->validate([
            'to' => ['required', Rule::enum(OperationStatus::class)],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);
        $to = OperationStatus::from($validated['to']);

        try {
            $transition($this->actor($request), $operation, $to, $validated['reason'] ?? null);
        } catch (InvalidOperation $e) {
            return redirect()->route('operations.show', $operation)->withErrors(['transition' => __($e->translationKey, $e->replace)]);
        }

        return redirect()->route('operations.show', $operation)->with('status', __('operations.flash.transitioned', ['status' => $to->label()]));
    }

    /**
     * Where each of her ships was last seen. Third-party data, shown with its age and feeding no
     * figure — but shown here, because looking it up somewhere else is one screen too many.
     *
     * @return array{positions: array<string, VesselPositionReport>, fleet: list<array{name: string, lat: float, lon: float, reported: string}>}
     */
    private function positions(Operation $operation): array
    {
        $vessels = $operation->operationVessels->loadMissing('vessel');
        $ids = $vessels->pluck('vessel_id')->all();

        $latest = $ids === [] ? collect() : VesselPositionReport::query()->whereIn('vessel_id', $ids)
            ->orderByDesc('reported_at')->orderByDesc('id')->get()
            ->unique('vessel_id')->keyBy('vessel_id');

        $positions = [];
        $fleet = [];
        foreach ($vessels as $parcel) {
            $position = $latest->get($parcel->vessel_id);
            if (! $position instanceof VesselPositionReport) {
                continue;
            }
            $positions[$parcel->vessel->ulid] = $position;
            $fleet[] = [
                'name' => $parcel->vessel->name,
                'lat' => (float) $position->latitude,
                'lon' => (float) $position->longitude,
                'reported' => $position->reported_at->toIso8601String(),
            ];
        }

        return ['positions' => $positions, 'fleet' => $fleet];
    }

    /**
     * The operation's own lifecycle as a strip: what is done (and when), where it stands, what is ahead.
     *
     * @return array{steps: list<array{status: OperationStatus, state: string, date: string|null}>, stepNumber: int, stepperPct: int, nextStep: OperationStatus|null}
     */
    private function lifecycle(Operation $operation, DisplayTime $time): array
    {
        $flow = array_filter(OperationStatus::cases(), fn (OperationStatus $status) => $status !== OperationStatus::Cancelled);
        // The first time each status was reached; the history is loaded newest first, so the earliest wins.
        $reached = $operation->statusChanges->keyBy(fn (OperationStatusChange $change): string => $change->to_status->value);
        $current = $operation->status;
        $position = $current === OperationStatus::Cancelled ? count($flow) - 1 : $current->order();

        $steps = [];
        foreach ($flow as $index => $status) {
            $change = $reached->get($status->value);
            $steps[] = [
                'status' => $status,
                'state' => match (true) {
                    $index < $position => 'done',
                    $index === $position => 'current',
                    default => 'ahead',
                },
                'date' => $change instanceof OperationStatusChange ? $time->local($change->changed_at)->isoFormat('D MMM') : null,
            ];
        }

        $next = $flow[$position + 1] ?? null;

        return [
            'steps' => $steps,
            'stepNumber' => $position + 1,
            'stepperPct' => (int) round($position / (count($flow) - 1) * 100),
            'nextStep' => $current->isTerminal() ? null : $next,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formData(?Operation $operation): array
    {
        $counterparties = fn (CounterpartyType $type): array => Counterparty::query()->active()->ofType($type)->orderBy('name')->limit(500)->pluck('name', 'ulid')->all();

        $units = [];
        foreach (UnitOfMeasure::cases() as $unit) {
            $units[$unit->value] = $unit->label().' ('.$unit->symbol().')';
        }

        return [
            'operation' => $operation,
            'commodities' => Commodity::query()->active()->orderBy('name')->limit(500)->pluck('name', 'ulid')->all(),
            'vessels' => Vessel::query()->whereNull('archived_at')->orderBy('name')->limit(500)->get(['ulid', 'name', 'imo_number'])
                ->mapWithKeys(fn (Vessel $v) => [$v->ulid => $v->name.($v->imo_number ? ' · IMO '.$v->imo_number : '')])->all(),
            'ports' => Port::query()->where('is_active', true)->orderBy('name')->limit(500)->get()->mapWithKeys(fn (Port $p) => [$p->ulid => $p->label().' · '.$p->timezone])->all(),
            'suppliers' => $counterparties(CounterpartyType::Supplier),
            'buyers' => $counterparties(CounterpartyType::Buyer),
            'agents' => $counterparties(CounterpartyType::Agent),
            'units' => $units,
            'etaLocal' => $operation !== null && $operation->eta_discharge !== null
                ? $operation->eta_discharge->setTimezone($operation->dischargePort->zone())->format('Y-m-d\TH:i')
                : null,
            'locked' => $operation !== null && $operation->status->locksKeyData(),
        ];
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
