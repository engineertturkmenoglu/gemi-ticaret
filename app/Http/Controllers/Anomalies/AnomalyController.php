<?php

declare(strict_types=1);

namespace App\Http\Controllers\Anomalies;

use App\Domain\Anomaly\Actions\SyncAnomalies;
use App\Domain\Anomaly\Actions\TriageAnomaly;
use App\Domain\Anomaly\Enums\AnomalyRule;
use App\Domain\Anomaly\Enums\AnomalySeverity;
use App\Domain\Anomaly\Enums\AnomalyStatus;
use App\Domain\Anomaly\Exceptions\InvalidTriage;
use App\Http\Controllers\Controller;
use App\Models\Anomaly;
use App\Models\CaseEvidence;
use App\Models\Operation;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class AnomalyController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Anomaly::class);

        return $this->list($request, null);
    }

    public function forOperation(Request $request, Operation $operation): View
    {
        Gate::authorize('viewAny', [Anomaly::class, $operation]);

        return $this->list($request, $operation);
    }

    private function list(Request $request, ?Operation $operation): View
    {
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['active', ...array_map(fn (AnomalyStatus $s) => $s->value, AnomalyStatus::cases())])],
            'severity' => ['nullable', Rule::enum(AnomalySeverity::class)],
            'rule' => ['nullable', Rule::enum(AnomalyRule::class)],
        ]);
        $status = $filters['status'] ?? 'active';

        $base = Anomaly::query()->when($operation, fn ($q, Operation $o) => $q->where('operation_id', $o->id));

        $anomalies = (clone $base)
            ->when($status === 'active', fn ($q) => $q->active(), fn ($q) => $q->where('status', $status))
            ->when($filters['severity'] ?? null, fn ($q, string $s) => $q->where('severity', $s))
            ->when($filters['rule'] ?? null, fn ($q, string $r) => $q->where('rule', $r))
            ->with(['operation:id,ulid,reference,vessel_id', 'operation.vessel:id,name', 'statusChangedBy:id,name'])
            ->orderByRaw("field(severity, 'critical', 'high', 'medium', 'low')")
            ->orderByDesc('last_detected_at')
            ->paginate(50)->withQueryString();

        $caseLinks = CaseEvidence::query()->where('evidence_type', 'anomaly')->whereIn('evidence_id', $anomalies->pluck('id'))
            ->with('caseFile:id,ulid,reference')->get()->mapWithKeys(fn (CaseEvidence $e) => [$e->evidence_id => $e->caseFile])->all();

        return view('anomalies.index', [
            'operation' => $operation,
            'anomalies' => $anomalies,
            'caseLinks' => $caseLinks,
            'filters' => [...$filters, 'status' => $status],
            'activeBySeverity' => (clone $base)->active()->toBase()->selectRaw('severity, count(*) as c')->groupBy('severity')->pluck('c', 'severity')->all(),
        ]);
    }

    public function detect(Operation $operation, SyncAnomalies $sync): RedirectResponse
    {
        Gate::authorize('detect', [Anomaly::class, $operation]);

        $counts = $sync($operation);

        return redirect()->route('operations.anomalies.index', $operation)->with('status', __('anomalies.flash.detected', $counts));
    }

    public function triage(Request $request, Anomaly $anomaly, TriageAnomaly $triage): RedirectResponse
    {
        Gate::authorize('triage', $anomaly);

        $input = $request->validate([
            'status' => ['required', Rule::enum(AnomalyStatus::class)],
            'reason' => ['nullable', 'string', 'max:2000'],
        ]);

        /** @var User $actor */
        $actor = $request->user();

        try {
            $triage($actor, $anomaly, AnomalyStatus::from($input['status']), $input['reason'] ?? null);
        } catch (InvalidTriage $e) {
            return back()->withErrors([$e->field => __($e->translationKey)]);
        }

        return back()->with('status', __('anomalies.flash.triaged'));
    }
}
