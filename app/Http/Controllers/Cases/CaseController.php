<?php

declare(strict_types=1);

namespace App\Http\Controllers\Cases;

use App\Domain\Cases\Actions\AddCaseNote;
use App\Domain\Cases\Actions\AttachCaseEvidence;
use App\Domain\Cases\Actions\OpenCase;
use App\Domain\Cases\Actions\RecordAgreement;
use App\Domain\Cases\Actions\RecordRecovery;
use App\Domain\Cases\Actions\SaveCaseDetails;
use App\Domain\Cases\Actions\TransitionCase;
use App\Domain\Cases\Enums\CaseNoteKind;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Exceptions\InvalidCase;
use App\Domain\Cases\Services\CaseCalendar;
use App\Domain\Cases\Services\CaseDraftFactory;
use App\Domain\Cases\Services\CaseRecoveryKpis;
use App\Domain\Cases\Services\ClaimDocumentChecklist;
use App\Domain\Intelligence\Services\AiGateway;
use App\Domain\Intelligence\Services\DraftClaimLetter;
use App\Domain\Invoicing\Services\InvoiceReconciliation;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cases\CaseRequest;
use App\Models\Anomaly;
use App\Models\CaseFile;
use App\Models\CompanyMembership;
use App\Models\Counterparty;
use App\Models\Invoice;
use App\Models\LaytimeCalculation;
use App\Models\Operation;
use App\Models\ReconciliationRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class CaseController extends Controller
{
    public function index(Request $request, CaseRecoveryKpis $kpis, CaseCalendar $calendar): View
    {
        Gate::authorize('viewAny', CaseFile::class);

        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['active', 'closed', ...array_map(fn (CaseStatus $s) => $s->value, CaseStatus::cases())])],
            'type' => ['nullable', Rule::enum(CaseType::class)],
            'operation' => ['nullable', 'ulid'],
        ]);

        $operation = isset($filters['operation'])
            ? Operation::query()->where('ulid', $filters['operation'])->first()
            : null;

        $cases = CaseFile::query()
            ->when($filters['status'] ?? null, fn ($q, string $status) => match ($status) {
                'active' => $q->whereNotIn('status', [CaseStatus::Recovered, CaseStatus::WrittenOff]),
                'closed' => $q->whereIn('status', [CaseStatus::Recovered, CaseStatus::WrittenOff]),
                default => $q->where('status', $status),
            })
            ->when($filters['type'] ?? null, fn ($q, string $type) => $q->where('type', $type))
            ->when($operation, fn ($q, Operation $o) => $q->where('operation_id', $o->id))
            ->with(['operation:id,ulid,reference', 'counterparty:id,name', 'owner:id,name'])
            ->latest('id')->cursorPaginate(30)->withQueryString();

        $timeBars = CaseFile::query()->whereNotNull('time_bar_on')->whereNotIn('status', [CaseStatus::Recovered, CaseStatus::WrittenOff])
            ->where(fn ($q) => $q->where('direction', 'payable')->orWhereIn('status', [CaseStatus::Open, CaseStatus::EvidenceGathering]))
            ->with('operation:id,ulid,reference')->orderBy('time_bar_on')->limit(10)->get();

        return view('cases.index', ['cases' => $cases, 'filters' => $filters, 'kpis' => $kpis->summary(), 'timeBars' => $timeBars, 'today' => $calendar->today()]);
    }

    public function create(Request $request, CaseDraftFactory $drafts, InvoiceReconciliation $reconciliation): View
    {
        $draft = match (true) {
            $request->filled('anomaly') => $drafts->fromAnomaly(Anomaly::query()->where('ulid', $request->string('anomaly')->toString())->with(['operation', 'subject'])->firstOrFail()),
            $request->filled('laytime') => $drafts->fromLaytime(LaytimeCalculation::query()->where('ulid', $request->string('laytime')->toString())->with(['operation', 'contract.counterparty'])->firstOrFail()),
            $request->filled('invoice') => $drafts->fromInvoice(Invoice::query()->where('ulid', $request->string('invoice')->toString())->with(['operation', 'counterparty', 'lines'])->firstOrFail(), $reconciliation),
            $request->filled('run') => $drafts->fromRun(ReconciliationRun::query()->where('ulid', $request->string('run')->toString())->with('operation')->firstOrFail()),
            default => $drafts->blank(Operation::query()->where('ulid', $request->string('operation')->toString())->firstOrFail()),
        };
        Gate::authorize('create', [CaseFile::class, $draft->operation]);

        return view('cases.create', [
            'draft' => $draft,
            ...$this->formOptions($draft->operation),
        ]);
    }

    public function store(CaseRequest $request, OpenCase $open): RedirectResponse
    {
        $operation = Operation::query()->where('ulid', $request->string('operation')->toString())->firstOrFail();
        Gate::authorize('create', [CaseFile::class, $operation]);

        $evidence = $this->resolveEvidence($request->input('evidence', []));
        $calculation = $request->filled('laytime_calculation')
            ? LaytimeCalculation::query()->where('ulid', $request->string('laytime_calculation')->toString())->where('operation_id', $operation->id)->first()
            : null;

        try {
            $case = $open($this->actor($request), $operation, $request->toData(), $evidence, $calculation, $calculation?->contract);
        } catch (InvalidCase $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('cases.show', $case)->with('status', __('cases.flash.opened', ['reference' => $case->reference]));
    }

    public function show(CaseFile $case, ClaimDocumentChecklist $checklist, DraftClaimLetter $letters): View
    {
        Gate::authorize('view', $case);

        $case->loadMissing(['operation.vessel', 'counterparty', 'owner', 'documents.uploadedBy', 'notes' => fn ($q) => $q->with('user:id,name')->orderByDesc('occurred_on')->orderByDesc('id'), 'evidence.subject']);

        $letterPack = $letters->pack($case);

        return view('cases.show', [
            'case' => $case,
            'checklist' => $checklist->for($case),
            'aiEnabled' => app(AiGateway::class)->isEnabled(),
            'letter' => $letters->stored($case, $letterPack, app()->getLocale()),
            'letterGaps' => count($letterPack->missing()),
            'attachable' => Anomaly::query()->where('operation_id', $case->operation_id)->active()
                ->whereNotIn('id', $case->evidence->where('evidence_type', 'anomaly')->pluck('evidence_id'))->limit(50)->get(),
            ...$this->formOptions($case->operation),
        ]);
    }

    public function update(CaseRequest $request, CaseFile $case, SaveCaseDetails $save): RedirectResponse
    {
        Gate::authorize('manage', $case);

        try {
            $save($this->actor($request), $case, $request->toData());
        } catch (InvalidCase $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('cases.show', $case)->with('status', __('cases.flash.saved'));
    }

    public function transition(Request $request, CaseFile $case, TransitionCase $transition): RedirectResponse
    {
        Gate::authorize('manage', $case);
        $input = $request->validate(['status' => ['required', Rule::enum(CaseStatus::class)], 'reason' => ['nullable', 'string', 'max:2000']]);

        try {
            $transition($this->actor($request), $case, CaseStatus::from($input['status']), $input['reason'] ?? null);
        } catch (InvalidCase $e) {
            return back()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('cases.show', $case)->with('status', __('cases.flash.transitioned'));
    }

    public function note(Request $request, CaseFile $case, AddCaseNote $add): RedirectResponse
    {
        Gate::authorize('manage', $case);
        $input = $request->validate([
            'kind' => ['required', Rule::in([CaseNoteKind::Note->value, CaseNoteKind::Correspondence->value])],
            'body' => ['required', 'string', 'max:10000'],
            'direction' => ['nullable', Rule::in(['in', 'out'])],
            'occurred_on' => ['required', 'date_format:Y-m-d'],
            'external_reference' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $add($this->actor($request), $case, CaseNoteKind::from($input['kind']), $input['body'], $this->date($input['occurred_on']), $input['direction'] ?? null, $input['external_reference'] ?? null);
        } catch (InvalidCase $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('cases.show', $case)->with('status', __('cases.flash.noted'));
    }

    public function recovery(Request $request, CaseFile $case, RecordRecovery $record): RedirectResponse
    {
        Gate::authorize('manage', $case);
        $input = $request->validate([
            'amount' => ['required', 'decimal:0,4', 'gt:0'],
            'received_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $record($this->actor($request), $case, (string) $input['amount'], $this->date($input['received_on']), $input['reference'] ?? null, $input['note'] ?? null);
        } catch (InvalidCase $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('cases.show', $case)->with('status', __('cases.flash.recovered'));
    }

    public function agreement(Request $request, CaseFile $case, RecordAgreement $record): RedirectResponse
    {
        Gate::authorize('manage', $case);
        $input = $request->validate([
            'amount' => ['required', 'decimal:0,4', 'gt:0'],
            'agreed_on' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $record($this->actor($request), $case, (string) $input['amount'], $this->date($input['agreed_on']), $input['note'] ?? null);
        } catch (InvalidCase $e) {
            return back()->withInput()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('cases.show', $case)->with('status', __('cases.flash.agreed'));
    }

    public function evidence(Request $request, CaseFile $case, AttachCaseEvidence $attach): RedirectResponse
    {
        Gate::authorize('manage', $case);
        $input = $request->validate(['anomaly' => ['required', 'ulid'], 'note' => ['nullable', 'string', 'max:500']]);
        $anomaly = Anomaly::query()->where('ulid', $input['anomaly'])->first();
        if ($anomaly === null) {
            return back()->withErrors(['evidence' => __('cases.errors.evidence_not_in_operation')]);
        }

        try {
            $attach($this->actor($request), $case, $anomaly, $input['note'] ?? null);
        } catch (InvalidCase $e) {
            return back()->withErrors([$e->field => __($e->translationKey)]);
        }

        return redirect()->route('cases.show', $case)->with('status', __('cases.flash.evidence_added'));
    }

    /**
     * Evidence references posted from a draft ("type:ulid"); only known types, resolved within the tenant.
     *
     * @return list<Model>
     */
    private function resolveEvidence(mixed $references): array
    {
        $models = [];
        foreach (is_array($references) ? $references : [] as $reference) {
            [$type, $ulid] = array_pad(explode(':', (string) $reference, 2), 2, '');
            $class = Relation::getMorphedModel($type);
            if (! in_array($type, AttachCaseEvidence::TYPES, true) || ! is_string($class) || $ulid === '') {
                continue;
            }
            /** @var class-string<Model> $class */
            $model = $class::query()->where('ulid', $ulid)->first();
            if ($model !== null) {
                $models[] = $model;
            }
        }

        return $models;
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(Operation $operation): array
    {
        return [
            'types' => CaseType::options(),
            'counterparties' => Counterparty::query()->active()->orderBy('name')->limit(300)->pluck('name', 'ulid')->all(),
            'members' => CompanyMembership::query()->with('user:id,ulid,name')->get()
                ->mapWithKeys(fn (CompanyMembership $m) => [$m->user->ulid => $m->user->name])->sort()->all(),
            'units' => array_merge(...array_map(fn ($d) => UnitOfMeasure::options($d), $operation->loadMissing('commodity')->commodity->measuredDimensions())),
        ];
    }

    /**
     * A calendar day as entered (no time zone shift: the day is the business fact).
     */
    private function date(string $value): CarbonImmutable
    {
        return (CarbonImmutable::createFromFormat('!Y-m-d', $value, 'UTC') ?: CarbonImmutable::now('UTC'))->startOfDay();
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
