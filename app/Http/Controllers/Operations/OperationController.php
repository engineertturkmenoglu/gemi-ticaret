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
use App\Http\Controllers\Controller;
use App\Http\Requests\Operations\OperationRequest;
use App\Models\Commodity;
use App\Models\Counterparty;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use App\Models\Vessel;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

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
            ->withCount('operationVessels')
            ->when($filters['q'] ?? null, fn ($q, string $term) => $q->where(fn ($w) => $w
                ->where('reference', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->orWhere('title', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->orWhereHas('vessel', fn ($v) => $v->where('name', 'like', '%'.addcslashes($term, '%_\\').'%'))))
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status', $status), fn ($q) => ($filters['q'] ?? null) ? $q : $q->open())
            ->when((bool) ($filters['attention'] ?? false), fn ($q) => $attention->scope($q));

        return view('operations.index', [
            'operations' => $query->orderByRaw('eta_discharge is null')->orderBy('eta_discharge')->orderByDesc('id')->paginate(25)->withQueryString(),
            'attentionCount' => $attention->scope(Operation::query()->open())->count(),
            'filters' => $filters,
            'statusOptions' => OperationStatus::options(),
            'attention' => $attention,
        ]);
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

    public function show(Operation $operation, OperationStateMachine $machine, OperationAttention $attention, PortCallProgress $progress, StatusSuggestion $suggestion, OperationProgressReport $report, CargoChainReport $chain, OperationVesselRegistry $vessels): View
    {
        Gate::authorize('view', $operation);

        $operation->load([
            'commodity', 'vessel', 'loadPort', 'dischargePort', 'supplier', 'buyer', 'agent',
            'statusChanges' => fn ($q) => $q->with('changedBy:id,name')->orderByDesc('changed_at'),
            'documents' => fn ($q) => $q->with('uploadedBy:id,name')->latest('id'),
            'contracts' => fn ($q) => $q->with('counterparty:id,name'),
            'sofEvents.type',
        ]);

        $discharge = $progress->snapshot($operation->sofEvents, PortSide::Discharge);
        $load = $progress->snapshot($operation->sofEvents, PortSide::Load);

        // Documents belong to this operation: reuse it instead of loading the parent per document.
        $operation->documents->each(fn ($document) => $document->setRelation('documentable', $operation));

        return view('operations.show', [
            'operation' => $operation,
            'transitions' => $machine->available($operation),
            'attentionReasons' => $attention->reasons($operation),
            'dischargeCall' => $discharge,
            'loadCall' => $load,
            'suggestion' => $suggestion->next($operation, $discharge),
            'suggestionEvidence' => $suggestion->evidence($discharge),
            'progress' => $report->for($operation),
            'chain' => $chain->for($operation),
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
