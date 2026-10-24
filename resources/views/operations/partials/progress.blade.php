{{-- Operation command panel: $progress is an OperationProgress.
     The discharge leads on its own, and everything else reads as one band of figures rather than a
     wall of boxes — whitespace does the separating, so any number of figures still lines up. --}}
@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
@php
    $p = $progress;
    $zone = $operation->dischargePort->zone();
    $pct = fn ($v) => App\Support\Numbers\LocaleDecimalFormatter::number($v, 1, app()->getLocale());
    $conf = fn (App\Domain\Reconciliation\Enums\DataConfidence $c) => '<span class="rounded bg-slate-100 px-1.5 py-0.5 text-[11px] text-slate-600">'.e($c->label()).'</span>';
    $r = $p->reconciliation;
    $severityOrder = ['critical', 'high', 'medium', 'low'];
    $severeExceptions = ($p->activeExceptions['critical'] ?? 0) + ($p->activeExceptions['high'] ?? 0) > 0;
@endphp
@if ($p->hasActivity())
    <section class="space-y-4" data-progress aria-label="{{ __('operations.progress.title') }}">
        {{-- The headline: how much is ashore, and how far that is through the cargo. --}}
        <div class="surface p-5 sm:p-6">
            <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
                <p class="field-label" data-progress-source="{{ $p->dischargedSource }}">{{ __('operations.progress.source.'.$p->dischargedSource) }}</p>
                <span class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-brand-50 px-2 py-0.5 text-[11px] font-medium text-brand-700 ring-1 ring-inset ring-brand-200" title="{{ $p->logistics->description() }}" data-logistics="{{ $p->logistics->value }}">{{ $p->logistics->label() }}</span>
                    {!! $conf($p->dischargedConfidence) !!}
                </span>
            </div>
            <p class="mt-2 text-4xl font-semibold leading-none tracking-tight text-slate-900" data-progress-discharged>
                {{ $quantities->format($p->discharged, scale: 3) }}@if ($p->progressPct !== null)<span class="ml-2 align-baseline text-xl font-normal text-slate-500">{{ $pct($p->progressPct) }} %</span>@endif
            </p>
            @if ($p->reference)
                <div class="mt-4 h-1.5 overflow-hidden rounded-full bg-slate-100" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) min(100, (float) (string) $p->progressPct) }}">
                    <div class="h-full rounded-full bg-brand-600" style="width: {{ min(100, max(0, (int) (string) $p->progressPct)) }}%"></div>
                </div>
                <p class="mt-2 flex flex-wrap items-center gap-2 text-sm text-slate-500">
                    {{ __('operations.progress.of_reference', ['reference' => $quantities->format($p->reference, scale: 3), 'remaining' => $quantities->format($p->remaining ?? $p->reference, scale: 3)]) }} {!! $conf($p->referenceConfidence) !!}
                </p>
            @endif
        </div>

        {{-- Everything else, in one band. --}}
        <dl class="stat-band">
            <x-stat :label="__('operations.progress.rate_24h')"
                    :value="$quantities->format($p->last24Hours, scale: 1)"
                    :tone="$p->isBehindRequiredRate() ? 'warning' : null"
                    data-progress-rate>
                @if ($p->averagePerDay)<span class="stat-note">{{ __('operations.progress.average', ['rate' => $quantities->format($p->averagePerDay, scale: 1)]) }}</span>@endif
                @if ($p->requiredPerDay)<span @class(['stat-note', 'font-medium text-amber-800' => $p->isBehindRequiredRate()])>{{ __('operations.progress.required', ['rate' => $quantities->format($p->requiredPerDay, scale: 1)]) }}</span>@endif
            </x-stat>

            <x-stat :label="__('operations.progress.completion')"
                    :value="$p->estimatedCompletion ? $p->estimatedCompletion->setTimezone($zone)->isoFormat('D MMM HH:mm') : '—'"
                    :note="$p->estimatedCompletion ? __('operations.progress.completion_help', ['zone' => $operation->dischargePort->timezone]) : __('operations.progress.no_estimate')"
                    data-progress-eta />

            @can('viewAny', [App\Models\TransportLeg::class, $operation])
                <x-stat :label="__('operations.progress.trips')" :value="$p->legs" :href="route('operations.trips.index', $operation)">
                    <span class="stat-note">{{ __('operations.progress.trips_detail', ['in_transit' => $p->inTransit, 'delivered' => $p->delivered, 'vehicles' => $p->activeVehicles24Hours]) }}</span>
                    @if ($p->averagePayload)<span class="stat-note">{{ __('operations.progress.payload', ['payload' => $quantities->format($p->averagePayload, scale: 2)]) }}</span>@endif
                </x-stat>
            @endcan

            @can('view', [App\Models\ReconciliationRun::class, $operation])
                <x-stat :label="__('operations.progress.variance')"
                        :value="$r ? ($r->varianceAbs->base->isPositive() ? '+' : '').$quantities->format($r->varianceAbs, scale: 3) : '—'"
                        :tone="$r?->isShortage() ? 'warning' : null"
                        :href="route('operations.reconciliation.show', $operation)"
                        data-progress-variance>
                    @if ($r)
                        <span class="stat-note">{{ $r->stage->label() }} · {{ __('reconciliation.comparisons.'.$r->headlineKey) }}</span>
                    @endif
                </x-stat>

                <x-stat :label="__('reconciliation.exposure')" :value="$r?->financialExposure?->format() ?? '—'" data-progress-exposure />
            @endcan

            @if ($p->laytime)
                @can('view', [App\Models\LaytimeCalculation::class, $operation])
                    @php
                        $lt = $p->laytime;
                    @endphp
                    <x-stat :label="$lt->isOnDemurrage() ? __('laytime.expired_at') : __('laytime.remaining')"
                            :value="$lt->isOnDemurrage()
                                ? $lt->laytimeExpiredAt?->setTimezone($zone)->isoFormat('D MMM HH:mm')
                                : intdiv($lt->remainingMinutes, 60).' h '.str_pad((string) ($lt->remainingMinutes % 60), 2, '0', STR_PAD_LEFT).' m'"
                            :tone="$lt->isOnDemurrage() ? 'critical' : null"
                            :href="route('operations.laytime.show', $operation)"
                            data-progress-laytime>
                        @if ($lt->isOnDemurrage())
                            <span class="stat-note">{{ __('laytime.demurrage') }} {{ $lt->demurrage?->format() ?? '—' }} · {{ $lt->stage->label() }}</span>
                        @else
                            <span class="stat-note">{{ __('laytime.allowed') }} {{ intdiv($lt->allowedMinutes, 60) }} h · {{ $lt->stage->label() }}</span>
                        @endif
                    </x-stat>
                @endcan
            @endif

            @can('viewAny', [App\Models\Anomaly::class, $operation])
                <x-stat :label="__('operations.progress.exceptions')"
                        :value="$p->exceptionCount()"
                        :tone="$severeExceptions ? 'critical' : null"
                        :href="route('operations.anomalies.index', $operation)"
                        data-progress-exceptions>
                    <span class="stat-note">
                        @foreach ($severityOrder as $sev)@if (($p->activeExceptions[$sev] ?? 0) > 0){{ __('anomalies.severities.'.$sev) }} {{ $p->activeExceptions[$sev] }} · @endif @endforeach
                        {{ __('operations.progress.open_cases', ['count' => $p->openCases]) }}
                    </span>
                </x-stat>
            @endcan
        </dl>
    </section>
@endif
