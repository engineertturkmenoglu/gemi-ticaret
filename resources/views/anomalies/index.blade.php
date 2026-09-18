@php
    use App\Domain\Anomaly\Enums\AnomalyRule;
    use App\Domain\Anomaly\Enums\AnomalySeverity;
    use App\Domain\Anomaly\Enums\AnomalyStatus;
    $time = app(App\Domain\Time\Services\DisplayTime::class);
    $severityClass = [
        'critical' => 'bg-red-600 text-white',
        'high' => 'bg-red-50 text-red-800 border border-red-200',
        'medium' => 'bg-amber-50 text-amber-900 border border-amber-200',
        'low' => 'bg-slate-100 text-slate-700',
    ];
    $listRoute = fn (array $query = []) => $operation ? route('operations.anomalies.index', [$operation, ...$query]) : route('anomalies.index', $query);
    $field = 'mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 sm:text-sm';
@endphp
<x-layouts.app :title="__('anomalies.title').($operation ? ' · '.$operation->reference : '')">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            @if ($operation)
                <a href="{{ route('operations.show', $operation) }}" class="text-sm text-brand-600 hover:underline">← {{ $operation->reference }}</a>
            @endif
            <p class="mt-1 text-sm text-slate-600">{{ __('anomalies.subtitle') }}</p>
        </div>
        @if ($operation)
            @can('detect', [App\Models\Anomaly::class, $operation])
                <form method="POST" action="{{ route('operations.anomalies.detect', $operation) }}">
                    @csrf
                    <x-button variant="secondary" data-detect>{{ __('anomalies.detect') }}</x-button>
                </form>
            @endcan
        @endif
    </div>

    @foreach (['reason', 'status'] as $key)
        @error($key)<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror
    @endforeach

    <dl class="grid grid-cols-2 gap-3 sm:grid-cols-4">
        @foreach (array_reverse(AnomalySeverity::cases()) as $severity)
            <a href="{{ $listRoute(['severity' => $severity->value]) }}" class="rounded-xl border border-slate-200 bg-white p-3 hover:border-brand-300" data-severity-count="{{ $severity->value }}">
                <dt class="text-xs text-slate-500">{{ $severity->label() }}</dt>
                <dd class="mt-1 text-xl font-semibold">{{ $activeBySeverity[$severity->value] ?? 0 }}</dd>
            </a>
        @endforeach
    </dl>

    <form method="GET" action="{{ $listRoute() }}" class="grid gap-2 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end">
        <x-select name="status" :label="__('anomalies.fields.status')" :options="['active' => __('anomalies.active')] + collect(AnomalyStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :selected="$filters['status']" />
        <x-select name="severity" :label="__('anomalies.fields.severity')" :options="collect(AnomalySeverity::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :selected="$filters['severity'] ?? null" :placeholder="__('anomalies.all')" />
        <x-select name="rule" :label="__('anomalies.fields.rule')" :options="collect(AnomalyRule::cases())->mapWithKeys(fn ($r) => [$r->value => $r->label()])->all()" :selected="$filters['rule'] ?? null" :placeholder="__('anomalies.all')" />
        <x-button variant="secondary">{{ __('ui.filter') }}</x-button>
    </form>

    @if ($anomalies->isEmpty())
        <x-card><p class="text-sm text-slate-500" data-empty>{{ __('anomalies.none') }}</p></x-card>
    @else
        <ul class="space-y-2">
            @foreach ($anomalies as $anomaly)
                <li class="rounded-xl border border-slate-200 bg-white p-3 shadow-sm" x-data="{ dismissing: false }" data-anomaly="{{ $anomaly->rule->value }}" data-anomaly-status="{{ $anomaly->status->value }}">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full px-2 py-0.5 text-xs font-semibold {{ $severityClass[$anomaly->severity->value] }}">{{ $anomaly->severity->label() }}</span>
                            <span class="font-semibold text-slate-900">{{ $anomaly->rule->label() }}</span>
                        </p>
                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ $anomaly->status->label() }}</span>
                    </div>
                    <p class="mt-1 text-sm text-slate-700">{{ $anomaly->description() }}</p>
                    <p class="mt-1 text-xs text-slate-500">
                        @unless ($operation)
                            <a class="text-brand-600 hover:underline" href="{{ route('operations.anomalies.index', $anomaly->operation) }}">{{ $anomaly->operation->reference }}</a>@if ($anomaly->operation->vessel) · {{ $anomaly->operation->vessel->name }}@endif ·
                        @endunless
                        {{ __('anomalies.detected', ['first' => $time->format($anomaly->first_detected_at), 'last' => $time->format($anomaly->last_detected_at)]) }}
                        @if (isset($anomaly->context['vehicle']))
                            · <a class="text-brand-600 hover:underline" href="{{ route('operations.trips.index', [$anomaly->operation, 'q' => $anomaly->context['vehicle']]) }}">{{ __('anomalies.open_trip') }}</a>
                        @elseif (isset($anomaly->context['case']))
                            · <a class="text-brand-600 hover:underline" href="{{ route('cases.show', $anomaly->context['case']) }}">{{ $anomaly->context['reference'] ?? __('cases.title') }}</a>
                        @elseif ($anomaly->subject_type === 'operation')
                            · <a class="text-brand-600 hover:underline" href="{{ route('operations.reconciliation.show', $anomaly->operation) }}">{{ __('reconciliation.open') }}</a>
                        @endif
                    </p>
                    @if ($anomaly->status_reason || $anomaly->statusChangedBy)
                        <p class="mt-1 text-xs text-slate-600">{{ __('anomalies.changed_by', ['name' => $anomaly->statusChangedBy?->name ?? __('audit.system_actor'), 'time' => $time->format($anomaly->status_changed_at ?? $anomaly->last_detected_at)]) }}@if ($anomaly->status_reason): {{ $anomaly->status_reason }}@endif</p>
                    @endif

                    @if (isset($caseLinks[$anomaly->id]))
                        <p class="mt-1 text-xs"><a class="text-brand-700 underline" href="{{ route('cases.show', $caseLinks[$anomaly->id]) }}">{{ __('cases.linked_case', ['reference' => $caseLinks[$anomaly->id]->reference]) }}</a></p>
                    @elseif ($anomaly->status->isActive())
                        @can('create', [App\Models\CaseFile::class, $anomaly->operation])
                            <p class="mt-1"><a class="text-xs font-medium text-brand-700 underline" href="{{ route('cases.create', ['anomaly' => $anomaly->ulid]) }}" data-open-case>{{ __('cases.open_from_anomaly') }}</a></p>
                        @endcan
                    @endif
                    @can('triage', $anomaly)
                        @if ($anomaly->status->manualTargets() !== [])
                            <div class="mt-2 flex flex-wrap gap-2">
                                @foreach ($anomaly->status->manualTargets() as $target)
                                    @if ($target === AnomalyStatus::Dismissed)
                                        <x-button type="button" variant="secondary" @click="dismissing = !dismissing">{{ __('anomalies.actions.dismissed') }}</x-button>
                                    @else
                                        <form method="POST" action="{{ route('anomalies.triage', $anomaly) }}">
                                            @csrf
                                            <input type="hidden" name="status" value="{{ $target->value }}">
                                            <x-button variant="secondary" data-triage="{{ $target->value }}">{{ __('anomalies.actions.'.$target->value) }}</x-button>
                                        </form>
                                    @endif
                                @endforeach
                            </div>
                            @if (in_array(AnomalyStatus::Dismissed, $anomaly->status->manualTargets(), true))
                                <form x-cloak x-show="dismissing" method="POST" action="{{ route('anomalies.triage', $anomaly) }}" class="mt-2 flex flex-col gap-2 border-t border-slate-100 pt-2 sm:flex-row sm:items-end">
                                    @csrf
                                    <input type="hidden" name="status" value="dismissed">
                                    <div class="flex-1"><x-input :id="'dismiss-'.$anomaly->ulid" name="reason" :label="__('anomalies.fields.reason')" required minlength="5" /></div>
                                    <x-button>{{ __('anomalies.actions.dismissed') }}</x-button>
                                </form>
                            @endif
                        @endif
                    @endcan
                </li>
            @endforeach
        </ul>
        {{ $anomalies->links() }}
    @endif
</x-layouts.app>
