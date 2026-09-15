{{-- Operation command panel: $progress is an OperationProgress. --}}
@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
@php
    $p = $progress;
    $zone = $operation->dischargePort->zone();
    $pct = fn ($v) => App\Support\Numbers\LocaleDecimalFormatter::number($v, 1, app()->getLocale());
    $conf = fn (App\Domain\Reconciliation\Enums\DataConfidence $c) => '<span class="rounded bg-slate-100 px-1 text-[11px] text-slate-600">'.e($c->label()).'</span>';
    $r = $p->reconciliation;
    $severityOrder = ['critical', 'high', 'medium', 'low'];
@endphp
@if ($p->hasActivity())
    <section class="space-y-3" data-progress aria-label="{{ __('operations.progress.title') }}">
        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="col-span-2 rounded-xl border border-slate-200 bg-white p-4">
                <dt class="flex items-center justify-between text-xs text-slate-500"><span>{{ __('operations.progress.discharged') }}</span>{!! $conf($p->dischargedConfidence) !!}</dt>
                <dd class="mt-1 text-2xl font-semibold" data-progress-discharged>{{ $quantities->format($p->discharged, scale: 3) }}@if ($p->progressPct !== null) <span class="text-base font-normal text-slate-500">· {{ $pct($p->progressPct) }} %</span>@endif</dd>
                @if ($p->reference)
                    <dd class="mt-2 h-2 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) min(100, (float) (string) $p->progressPct) }}"><div class="h-2 rounded-full bg-brand-600" style="width: {{ min(100, max(0, (int) (string) $p->progressPct)) }}%"></div></dd>
                    <dd class="mt-1 flex items-center gap-2 text-xs text-slate-500">{{ __('operations.progress.of_reference', ['reference' => $quantities->format($p->reference, scale: 3), 'remaining' => $quantities->format($p->remaining ?? $p->reference, scale: 3)]) }} {!! $conf($p->referenceConfidence) !!}</dd>
                @endif
            </div>
            <div @class(['rounded-xl border bg-white p-4', 'border-amber-300' => $p->isBehindRequiredRate(), 'border-slate-200' => ! $p->isBehindRequiredRate()])>
                <dt class="text-xs text-slate-500">{{ __('operations.progress.rate_24h') }}</dt>
                <dd class="mt-1 text-xl font-semibold" data-progress-rate>{{ $quantities->format($p->last24Hours, scale: 1) }}</dd>
                @if ($p->averagePerDay)<dd class="text-xs text-slate-500">{{ __('operations.progress.average', ['rate' => $quantities->format($p->averagePerDay, scale: 1)]) }}</dd>@endif
                @if ($p->requiredPerDay)<dd @class(['text-xs', 'text-amber-800 font-medium' => $p->isBehindRequiredRate(), 'text-slate-500' => ! $p->isBehindRequiredRate()])>{{ __('operations.progress.required', ['rate' => $quantities->format($p->requiredPerDay, scale: 1)]) }}</dd>@endif
            </div>
            <div class="rounded-xl border border-slate-200 bg-white p-4">
                <dt class="flex items-center justify-between text-xs text-slate-500"><span>{{ __('operations.progress.completion') }}</span>@if ($p->estimatedCompletion){!! $conf(App\Domain\Reconciliation\Enums\DataConfidence::Estimated) !!}@endif</dt>
                <dd class="mt-1 text-xl font-semibold" data-progress-eta>{{ $p->estimatedCompletion ? $p->estimatedCompletion->setTimezone($zone)->isoFormat('D MMM HH:mm') : '—' }}</dd>
                <dd class="text-xs text-slate-500">{{ $p->estimatedCompletion ? __('operations.progress.completion_help', ['zone' => $operation->dischargePort->timezone]) : __('operations.progress.no_estimate') }}</dd>
            </div>
        </dl>

        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            @can('viewAny', [App\Models\TransportLeg::class, $operation])
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <dt class="text-xs text-slate-500">{{ __('operations.progress.trips') }}</dt>
                    <dd class="mt-1 text-xl font-semibold">{{ $p->legs }}</dd>
                    <dd class="text-xs text-slate-500">{{ __('operations.progress.trips_detail', ['in_transit' => $p->inTransit, 'delivered' => $p->delivered, 'vehicles' => $p->activeVehicles24Hours]) }}</dd>
                    @if ($p->averagePayload)<dd class="text-xs text-slate-500">{{ __('operations.progress.payload', ['payload' => $quantities->format($p->averagePayload, scale: 2)]) }}</dd>@endif
                </div>
            @endcan
            @can('view', [App\Models\ReconciliationRun::class, $operation])
                <a href="{{ route('operations.reconciliation.show', $operation) }}" @class(['block rounded-xl border bg-white p-4 hover:border-brand-300', 'border-amber-300' => $r?->withinTolerance === false, 'border-slate-200' => $r?->withinTolerance !== false]) data-progress-variance>
                    <dt class="flex items-center justify-between text-xs text-slate-500"><span>{{ __('operations.progress.variance') }}</span>@if ($r){!! $conf($r->confidence) !!}@endif</dt>
                    @if ($r)
                        <dd @class(['mt-1 text-xl font-semibold', 'text-amber-700' => $r->isShortage()])>{{ ($r->varianceAbs->base->isPositive() ? '+' : '').$quantities->format($r->varianceAbs, scale: 3) }}</dd>
                        <dd class="text-xs text-slate-500">{{ $r->stage->label() }} · {{ __('reconciliation.comparisons.'.$r->headlineKey) }}</dd>
                    @else
                        <dd class="mt-1 text-xl font-semibold">—</dd>
                    @endif
                </a>
                <div class="rounded-xl border border-slate-200 bg-white p-4">
                    <dt class="text-xs text-slate-500">{{ __('reconciliation.exposure') }}</dt>
                    <dd class="mt-1 text-xl font-semibold" data-progress-exposure>{{ $r?->financialExposure?->format() ?? '—' }}</dd>
                </div>
            @endcan
            @if ($p->laytime)
                @can('view', [App\Models\LaytimeCalculation::class, $operation])
                    @php($lt = $p->laytime)
                    <a href="{{ route('operations.laytime.show', $operation) }}" @class(['block rounded-xl border bg-white p-4 hover:border-brand-300', 'border-red-300' => $lt->isOnDemurrage(), 'border-slate-200' => ! $lt->isOnDemurrage()]) data-progress-laytime>
                        <dt class="flex items-center justify-between text-xs text-slate-500"><span>{{ $lt->isOnDemurrage() ? __('laytime.expired_at') : __('laytime.remaining') }}</span>{!! $conf($lt->confidence) !!}</dt>
                        @if ($lt->isOnDemurrage())
                            <dd class="mt-1 text-xl font-semibold text-red-700">{{ $lt->laytimeExpiredAt?->setTimezone($zone)->isoFormat('D MMM HH:mm') }}</dd>
                            <dd class="text-xs text-slate-500">{{ __('laytime.demurrage') }} {{ $lt->demurrage?->format() ?? '—' }} · {{ $lt->stage->label() }}</dd>
                        @else
                            <dd class="mt-1 text-xl font-semibold">{{ intdiv($lt->remainingMinutes, 60) }} h {{ str_pad((string) ($lt->remainingMinutes % 60), 2, '0', STR_PAD_LEFT) }} m</dd>
                            <dd class="text-xs text-slate-500">{{ __('laytime.allowed') }} {{ intdiv($lt->allowedMinutes, 60) }} h · {{ $lt->stage->label() }}</dd>
                        @endif
                    </a>
                @endcan
            @endif
            @can('viewAny', [App\Models\Anomaly::class, $operation])
                <a href="{{ route('operations.anomalies.index', $operation) }}" @class(['block rounded-xl border bg-white p-4 hover:border-brand-300', 'border-red-300' => ($p->activeExceptions['critical'] ?? 0) + ($p->activeExceptions['high'] ?? 0) > 0, 'border-slate-200' => ($p->activeExceptions['critical'] ?? 0) + ($p->activeExceptions['high'] ?? 0) === 0]) data-progress-exceptions>
                    <dt class="text-xs text-slate-500">{{ __('operations.progress.exceptions') }}</dt>
                    <dd class="mt-1 text-xl font-semibold">{{ $p->exceptionCount() }}</dd>
                    <dd class="text-xs text-slate-500">
                        @foreach ($severityOrder as $sev)@if (($p->activeExceptions[$sev] ?? 0) > 0){{ __('anomalies.severities.'.$sev) }} {{ $p->activeExceptions[$sev] }} · @endif @endforeach
                        {{ __('operations.progress.open_cases', ['count' => $p->openCases]) }}
                    </dd>
                </a>
            @endcan
        </dl>
    </section>
@endif
