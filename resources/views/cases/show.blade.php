@php
    use App\Domain\Cases\Enums\CaseNoteKind;
    use App\Domain\Cases\Enums\CaseStatus;
    use Carbon\CarbonImmutable;
    $time = app(App\Domain\Time\Services\DisplayTime::class);
    $today = app(App\Domain\Cases\Services\CaseCalendar::class)->today()->format('Y-m-d');
    $canManage = auth()->user()?->can('manage', $case);
    $values = new App\Domain\Cases\DTOs\CaseData($case->type, $case->title, $case->currency, $case->description, $case->counterparty, $case->owner, $case->amount_detected, $case->amount_claimed, $case->quantity(), $case->time_bar_on, $case->direction);
    $payable = $case->direction === App\Domain\Cases\Enums\ClaimDirection::Payable;
@endphp
<x-layouts.app :title="$case->reference">
    <x-operation-nav :operation="$case->operation" current="cases" />

    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <a href="{{ route('cases.index') }}" class="text-sm text-brand-600 hover:underline">← {{ __('cases.title') }}</a>
            <h1 class="mt-1 text-lg font-semibold text-slate-900">{{ $case->reference }} · {{ $case->title }}</h1>
            <p class="text-sm text-slate-600">{{ $case->type->label() }} · <a class="text-brand-600 hover:underline" href="{{ route('operations.show', $case->operation) }}">{{ $case->operation->reference }}</a>@if ($case->counterparty) · {{ __('cases.against', ['name' => $case->counterparty->name]) }}@endif @if ($case->owner) · {{ __('cases.owned_by', ['name' => $case->owner->name]) }}@endif</p>
        </div>
        <div class="flex flex-wrap gap-2 self-start">
            <span @class(['rounded-full px-3 py-1 text-xs font-semibold', 'bg-emerald-100 text-emerald-900' => ! $payable, 'bg-orange-100 text-orange-900' => $payable]) data-case-direction="{{ $case->direction->value }}">{{ $case->direction->label() }}</span>
            <span class="rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-700 ring-1 ring-inset ring-brand-200" data-case-status="{{ $case->status->value }}">{{ $case->status->label() }}</span>
        </div>
    </div>

    @can('exportPack', $case)
        <div class="flex flex-wrap gap-2" data-claim-pack>
            <x-button variant="secondary" :href="route('cases.pack', $case)"><svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.75 2.75a.75.75 0 0 0-1.5 0v8.614L6.295 8.235a.75.75 0 1 0-1.09 1.03l4.25 4.5a.75.75 0 0 0 1.09 0l4.25-4.5a.75.75 0 0 0-1.09-1.03l-2.955 3.129V2.75Z"/><path d="M3.5 12.75a.75.75 0 0 0-1.5 0v2.5A2.75 2.75 0 0 0 4.75 18h10.5A2.75 2.75 0 0 0 18 15.25v-2.5a.75.75 0 0 0-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5Z"/></svg>{{ __('documents.pdf.download_pack') }}</x-button>
            <x-button variant="secondary" :href="route('cases.pack.archive', $case)"><svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.75 2.75a.75.75 0 0 0-1.5 0v8.614L6.295 8.235a.75.75 0 1 0-1.09 1.03l4.25 4.5a.75.75 0 0 0 1.09 0l4.25-4.5a.75.75 0 0 0-1.09-1.03l-2.955 3.129V2.75Z"/><path d="M3.5 12.75a.75.75 0 0 0-1.5 0v2.5A2.75 2.75 0 0 0 4.75 18h10.5A2.75 2.75 0 0 0 18 15.25v-2.5a.75.75 0 0 0-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5Z"/></svg>{{ __('documents.pdf.download_pack_archive') }}</x-button>
        </div>
    @endcan

    @foreach (['status', 'reason', 'amount', 'received_on', 'body', 'direction', 'occurred_on', 'evidence', 'title', 'currency'] as $key)
        @error($key)<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror
    @endforeach

    <dl class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        <div class="rounded-xl border border-slate-200 bg-white p-3"><dt class="text-xs text-slate-500">{{ __('cases.fields.amount_detected') }}</dt><dd class="mt-1 text-xl font-semibold">{{ $case->detected()?->format() ?? '—' }}</dd>@if ($case->quantity())<dd class="text-xs text-slate-500">{{ app(App\Domain\Measurement\Services\QuantityFormatter::class)->format($case->quantity(), scale: 3) }}</dd>@endif</div>
        <div class="rounded-xl border border-slate-200 bg-white p-3"><dt class="text-xs text-slate-500">{{ __('cases.fields.amount_claimed') }}</dt><dd class="mt-1 text-xl font-semibold">{{ $case->claimed()?->format() ?? '—' }}</dd>@if ($case->submitted_at)<dd class="text-xs text-slate-500">{{ __('cases.submitted_at', ['time' => $time->format($case->submitted_at)]) }}</dd>@endif</div>
        <div class="rounded-xl border border-slate-200 bg-white p-3"><dt class="text-xs text-slate-500">{{ __('cases.fields.amount_agreed') }}</dt><dd class="mt-1 text-xl font-semibold" data-agreed>{{ $case->agreed()?->format() ?? '—' }}</dd>@if ($case->agreed_on)<dd class="text-xs text-slate-500">{{ $case->agreed_on->format('d.m.Y') }}</dd>@endif</div>
        <div class="rounded-xl border border-emerald-200 bg-white p-3"><dt class="text-xs text-slate-500">{{ $payable ? __('cases.fields.amount_paid') : __('cases.fields.amount_recovered') }}</dt><dd class="mt-1 text-xl font-semibold text-emerald-700" data-recovered>{{ $case->recovered()->format() }}</dd></div>
        <div @class(['rounded-xl border bg-white p-3', 'border-red-300' => $case->time_bar_on && ! $case->status->isClosed() && $case->time_bar_on->lessThanOrEqualTo(now()->addDays(14)), 'border-slate-200' => ! ($case->time_bar_on && ! $case->status->isClosed() && $case->time_bar_on->lessThanOrEqualTo(now()->addDays(14)))])>
            <dt class="text-xs text-slate-500">{{ __('cases.fields.time_bar_on') }}</dt>
            <dd class="mt-1 text-xl font-semibold">{{ $case->time_bar_on?->format('d.m.Y') ?? '—' }}</dd>
            @if ($case->time_bar_on && ! $case->status->isClosed())<dd class="text-xs text-slate-500">{{ __('cases.days_left', ['days' => (int) CarbonImmutable::parse(app(App\Domain\Cases\Services\CaseCalendar::class)->today()->toDateString(), 'UTC')->diffInDays($case->time_bar_on, false)]) }}</dd>@endif
        </div>
    </dl>

    @if ($checklist !== [])
        <x-card :title="__('cases.checklist_title')" :description="$payable ? __('cases.checklist_help_payable') : __('cases.checklist_help')">
            <ul class="grid gap-2 text-sm sm:grid-cols-2" data-checklist>
                @foreach ($checklist as $item)
                    <li class="flex items-center gap-2" data-checklist-item="{{ $item['key'] }}" data-present="{{ $item['present'] ? '1' : '0' }}">
                        <span @class(['inline-flex h-5 w-5 items-center justify-center rounded-full text-xs', 'bg-emerald-100 text-emerald-800' => $item['present'], 'bg-red-100 text-red-800' => ! $item['present']])>{{ $item['present'] ? '✓' : '!' }}</span>
                        {{ __('cases.checklist.'.$item['key']) }}
                    </li>
                @endforeach
            </ul>
            @if ($case->laytimeCalculation && auth()->user()?->can('view', [App\Models\LaytimeCalculation::class, $case->operation]))
                <p class="mt-2 text-xs"><a class="text-brand-700 underline" href="{{ route('operations.laytime.show', $case->operation) }}">{{ __('cases.laytime_link', ['fingerprint' => substr($case->laytimeCalculation->fingerprint, 0, 12)]) }}</a></p>
            @endif
        </x-card>
    @endif

    @if ($case->description)
        <x-card><p class="whitespace-pre-line text-sm text-slate-700">{{ $case->description }}</p></x-card>
    @endif

    @if ($canManage)
        <x-card :title="__('cases.workflow_title')">
            <div class="flex flex-wrap gap-2" x-data="{ target: null }">
                @foreach ($case->status->allowedTargets() as $target)
                    <x-button type="button" variant="secondary" @click="target = '{{ $target->value }}'" data-target="{{ $target->value }}">{{ __('cases.actions.'.$target->value) }}</x-button>
                @endforeach
                <form x-cloak x-show="target" method="POST" action="{{ route('cases.transition', $case) }}" class="flex w-full flex-col gap-2 border-t border-slate-100 pt-2 sm:flex-row sm:items-end">
                    @csrf
                    <input type="hidden" name="status" :value="target">
                    <div class="flex-1"><x-input id="transition-reason" name="reason" :label="__('cases.fields.reason')" :hint="__('cases.hints.reason')" /></div>
                    <x-button data-confirm-transition>{{ __('ui.save') }}</x-button>
                </form>
            </div>
        </x-card>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <x-card :title="__('cases.evidence_title')">
            @if ($case->evidence->isEmpty())
                <p class="text-sm text-slate-500">{{ __('cases.no_evidence') }}</p>
            @else
                <ul class="divide-y divide-slate-100 text-sm" data-evidence>
                    @foreach ($case->evidence as $item)
                        <li class="py-2"><span class="text-xs uppercase text-slate-500">{{ __('cases.evidence_types.'.$item->evidence_type) }}</span><br>
                            @if ($item->subject) @include('cases.partials.evidence-label', ['subject' => $item->subject]) @else — @endif
                            @if ($item->note)<span class="text-slate-500"> · {{ $item->note }}</span>@endif
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($canManage && $attachable->isNotEmpty())
                <form method="POST" action="{{ route('cases.evidence.store', $case) }}" class="mt-3 flex flex-col gap-2 border-t border-slate-100 pt-3 sm:flex-row sm:items-end">
                    @csrf
                    <div class="flex-1"><x-select name="anomaly" :label="__('cases.attach_anomaly')" :options="$attachable->mapWithKeys(fn ($a) => [$a->ulid => $a->rule->label().' · '.($a->context['vehicle'] ?? $a->severity->label())])->all()" /></div>
                    <x-button variant="secondary">{{ __('cases.attach') }}</x-button>
                </form>
            @endif
        </x-card>

        <x-card :title="__('cases.timeline_title')">
            @if ($canManage)
                <form method="POST" action="{{ route('cases.notes.store', $case) }}" class="mb-4 space-y-2" x-data="{ kind: 'note' }">
                    @csrf
                    <div class="grid gap-2 sm:grid-cols-3">
                        <x-select name="kind" :label="__('cases.fields.kind')" :options="['note' => __('cases.note_kinds.note'), 'correspondence' => __('cases.note_kinds.correspondence')]" x-model="kind" />
                        <div x-show="kind === 'correspondence'"><x-select name="direction" :label="__('cases.fields.direction')" :options="['out' => __('cases.directions.out'), 'in' => __('cases.directions.in')]" /></div>
                        <x-input name="occurred_on" type="date" :label="__('cases.fields.occurred_on')" :value="$today" required />
                    </div>
                    <div>
                        <label for="body" class="block text-sm font-medium text-slate-700">{{ __('cases.fields.body') }}</label>
                        <textarea id="body" name="body" rows="3" required class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 sm:text-sm"></textarea>
                    </div>
                    <x-input name="external_reference" :label="__('cases.fields.external_reference')" optional />
                    <x-button variant="secondary">{{ __('cases.add_note') }}</x-button>
                </form>
            @endif
            <ol class="space-y-3 text-sm" data-timeline>
                @foreach ($case->notes as $note)
                    <li class="border-l-2 pl-3 {{ $note->kind === CaseNoteKind::Recovery ? 'border-emerald-400' : ($note->kind === CaseNoteKind::StatusChange ? 'border-slate-400' : 'border-brand-300') }}" data-note="{{ $note->kind->value }}">
                        <p class="text-xs text-slate-500">{{ $note->occurred_on->format('d.m.Y') }} · {{ $note->user?->name }} · {{ $note->kind->label() }}@if ($note->direction) ({{ __('cases.directions.'.$note->direction) }})@endif @if ($note->external_reference) · {{ $note->external_reference }}@endif</p>
                        @if ($note->kind === CaseNoteKind::StatusChange)
                            <p>{{ __('cases.status_line', ['from' => $note->from_status?->label(), 'to' => $note->to_status?->label()]) }}</p>
                        @elseif ($note->kind === CaseNoteKind::Recovery)
                            <p class="font-medium text-emerald-800">{{ __($payable ? 'cases.payment_line' : 'cases.recovery_line', ['amount' => $note->money()?->format()]) }}</p>
                        @elseif ($note->kind === CaseNoteKind::Agreement)
                            <p class="font-medium text-slate-900">{{ __('cases.agreement_line', ['amount' => $note->money()?->format()]) }}</p>
                        @endif
                        @if ($note->body)<p class="whitespace-pre-line text-slate-700">{{ $note->body }}</p>@endif
                    </li>
                @endforeach
            </ol>
        </x-card>
    </div>

    @if ($canManage && in_array($case->status, [CaseStatus::Submitted, CaseStatus::Negotiating], true))
        <x-card :title="__('cases.agreement_title')" :description="__('cases.agreement_help', ['currency' => $case->currency])">
            <form method="POST" action="{{ route('cases.agreements.store', $case) }}" class="grid gap-2 sm:grid-cols-4 sm:items-end">
                @csrf
                <x-input id="agreement-amount" name="amount" inputmode="decimal" :label="__('cases.fields.amount').' ('.$case->currency.')'" required />
                <x-input id="agreement-on" name="agreed_on" type="date" :label="__('cases.fields.agreed_on')" :value="$today" required />
                <x-input id="agreement-note" name="note" :label="__('cases.fields.body')" optional />
                <x-button variant="secondary">{{ __('cases.record_agreement') }}</x-button>
            </form>
        </x-card>
    @endif

    @if ($canManage && in_array($case->status, [CaseStatus::Submitted, CaseStatus::Negotiating, CaseStatus::Recovered], true))
        <x-card :title="$payable ? __('cases.payment_title') : __('cases.recovery_title')" :description="__('cases.recovery_help', ['currency' => $case->currency])">
            <form method="POST" action="{{ route('cases.recoveries.store', $case) }}" class="grid gap-2 sm:grid-cols-4 sm:items-end">
                @csrf
                <x-input name="amount" inputmode="decimal" :label="__('cases.fields.amount').' ('.$case->currency.')'" required />
                <x-input name="received_on" type="date" :label="__('cases.fields.received_on')" :value="$today" required />
                <x-input name="reference" :label="__('cases.fields.external_reference')" optional />
                <x-button>{{ $payable ? __('cases.record_payment') : __('cases.record_recovery') }}</x-button>
            </form>
        </x-card>
    @endif

    @include('documents.panel', ['parent' => $case, 'documents' => $case->documents])

    @can('draftLetter', $case)
        <x-card :title="__('ai.letter.title')" :description="__('ai.letter.help')">
            @error('ai')<div role="alert" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" data-ai-error>{{ $message }}</div>@enderror
            @error('body')<div role="alert" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror

            @if (! $aiEnabled)
                <p class="text-sm text-slate-600" data-ai-off>{{ __('ai.explain.disabled') }}</p>
            @else
                <form method="POST" action="{{ route('cases.letter.draft', $case) }}">
                    @csrf
                    @if ($letter)<input type="hidden" name="refresh" value="1">@endif
                    <x-button variant="secondary" data-draft-letter>{{ $letter ? __('ai.letter.again') : __('ai.letter.draft') }}</x-button>
                    @if ($letterGaps > 0)<span class="ml-2 text-xs text-amber-800" data-letter-gaps>{{ __('ai.letter.gaps', ['count' => $letterGaps]) }}</span>@endif
                </form>
            @endif

            @if ($letter)
                <form method="POST" action="{{ route('cases.letter.send', $case) }}" class="mt-4 space-y-3">
                    @csrf
                    <div>
                        <label for="letter-body" class="block text-sm font-medium text-slate-700">{{ __('ai.letter.body') }}</label>
                        <textarea id="letter-body" name="body" rows="16" class="mt-1 block w-full rounded-lg border border-slate-300 px-3 py-2 font-mono text-sm" data-letter-body>{{ old('body', $letter->body) }}</textarea>
                        <p class="mt-1 text-xs text-slate-500">{{ __('ai.letter.body_hint', ['model' => $letter->interaction?->model ?? '—', 'version' => $letter->prompt_version]) }}</p>
                    </div>
                    <div class="flex flex-col gap-2 sm:flex-row sm:items-end">
                        <div class="sm:w-64"><x-input name="external_reference" :label="__('cases.fields.external_reference')" optional /></div>
                        <x-button data-send-letter>{{ __('ai.letter.save') }}</x-button>
                    </div>
                </form>
            @endif
        </x-card>
    @endcan

    @if ($canManage && ! $case->status->isClosed())
        <x-card :title="__('cases.edit_title')">
            <form method="POST" action="{{ route('cases.update', $case) }}" class="space-y-4">
                @csrf
                @method('PUT')
                @include('cases.partials.form', ['values' => $values])
                <x-button>{{ __('ui.save') }}</x-button>
            </form>
        </x-card>
    @endif
</x-layouts.app>
