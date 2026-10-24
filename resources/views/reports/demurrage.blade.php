@php
    use App\Domain\Reporting\Services\DemurrageClaimsReport;
    use App\Support\Numbers\LocaleDecimalFormatter;
    use Brick\Math\BigDecimal;

    $locale = app()->getLocale();
    $hours = fn (int $minutes): string => __('reports.demurrage.hours_value', ['hours' => LocaleDecimalFormatter::number(BigDecimal::of(DemurrageClaimsReport::hours($minutes)), 1, $locale)]);
    $laytime = $report['laytime'];
    $receivable = $report['claims']['receivable'];
    $payable = $report['claims']['payable'];
    $causes = $report['causes'];
    $peakCause = max(1, ...array_map(fn ($c) => $c['minutes'], $causes ?: [['minutes' => 1]]));
@endphp
<x-layouts.app :title="__('reports.demurrage.title')">
    @include('reports.partials.toolbar', [
        'title' => __('reports.demurrage.title'), 'lede' => __('reports.demurrage.lede'),
        'route' => 'reports.demurrage', 'exportRoute' => 'reports.demurrage.export',
    ])

    <dl @class(['stat-band', 'lg:grid-cols-5' => $canSeeMoney]) data-report-totals>
        @if ($canSeeMoney)
            <x-stat :label="__('reports.demurrage.paid')" :value="$laytime['demurragePaid']?->format() ?? '—'" icon="clock" accent="rose" :tone="$laytime['demurragePaid']?->amount->isPositive() ? 'critical' : null" data-figure="paid" />
            <x-stat :label="__('reports.demurrage.earned')" :value="$laytime['demurrageEarned']?->format() ?? '—'" icon="banknotes" accent="emerald" :tone="$laytime['demurrageEarned']?->amount->isPositive() ? 'positive' : null" data-figure="earned"
                    :note="__('reports.demurrage.despatch_owed').': '.($laytime['despatchOwed']?->format() ?? '—')" />
            <x-stat :label="__('reports.demurrage.despatch_earned')" :value="$laytime['despatchEarned']?->format() ?? '—'" icon="check" accent="cyan" data-figure="despatch" />
        @endif
        <x-stat :label="__('reports.demurrage.hours')" :value="$hours($laytime['minutesOnDemurrage'])" icon="clock" accent="amber" data-figure="hours"
                :note="trans_choice('reports.demurrage.calls', count($report['calls']), ['count' => count($report['calls'])])" />
        <x-stat :label="__('reports.demurrage.recovery')" :value="$receivable['recoveryPct'] !== null ? LocaleDecimalFormatter::number($receivable['recoveryPct'], 1, $locale).' %' : '—'" icon="chart" accent="violet"
                :note="__('reports.demurrage.recovery_note')" data-figure="recovery" />
    </dl>

    <div class="grid items-start gap-5 xl:grid-cols-5 [&>*]:min-w-0">
        {{-- Where the time went: each cause as a bar, coloured by whether laytime ran through it. --}}
        <x-card :title="__('reports.demurrage.causes_title')" :description="__('reports.demurrage.causes_help')" class="xl:col-span-3" data-causes>
            @if ($causes === [])
                <p class="text-sm text-slate-500">{{ __('reports.demurrage.empty_causes') }}</p>
            @else
                <ul class="space-y-3">
                    @foreach ($causes as $cause)
                        <li class="grid grid-cols-[1fr_auto] gap-y-1.5 sm:grid-cols-[minmax(0,12rem)_1fr_5.5rem] items-center gap-3 text-sm" data-cause="{{ $cause['type']->code }}">
                            <span class="min-w-0">
                                <span class="block truncate font-medium text-slate-800">{{ $cause['type']->label() }}</span>
                                <span class="text-xs text-slate-500">{{ trans_choice('reports.demurrage.events', $cause['events'], ['count' => $cause['events']]) }} ·
                                    <span @class(['font-medium', 'text-amber-700' => $cause['counts'], 'text-slate-500' => ! $cause['counts']])>{{ __($cause['counts'] ? 'reports.demurrage.counts' : 'reports.demurrage.excluded') }}</span></span>
                            </span>
                            <span class="order-last col-span-2 h-3 overflow-hidden rounded-full bg-slate-100 sm:order-none sm:col-span-1">
                                <span class="block h-full rounded-full {{ $cause['counts'] ? 'bg-gradient-to-r from-amber-500 to-orange-500' : 'bg-gradient-to-r from-slate-400 to-slate-300' }}" style="width: {{ max(3, (int) round($cause['minutes'] * 100 / $peakCause)) }}%"></span>
                            </span>
                            <span class="text-right font-semibold tabular-nums text-slate-800">{{ $hours($cause['minutes']) }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        <x-card :title="__('reports.demurrage.ports_title')" class="xl:col-span-2" data-ports>
            @if ($report['ports'] === [])
                <p class="text-sm text-slate-500">{{ __('reports.demurrage.empty_calls') }}</p>
            @else
                <ul class="divide-y divide-slate-100 text-sm">
                    @foreach ($report['ports'] as $port)
                        <li class="flex items-center justify-between gap-3 py-2.5">
                            <span><span class="font-semibold text-slate-900">{{ $port['port'] }}</span><span class="block text-xs text-slate-500">{{ trans_choice('reports.demurrage.calls', $port['calls'], ['count' => $port['calls']]) }} · {{ $hours($port['demurrageMinutes']) }}</span></span>
                            @if ($canSeeMoney)
                                <span class="text-right text-xs">
                                    <span class="block font-semibold tabular-nums text-red-600">{{ __('reports.demurrage.we_pay') }} {{ $port['payable']?->format() }}</span>
                                    <span class="block font-semibold tabular-nums text-emerald-700">{{ __('reports.demurrage.we_receive') }} {{ $port['receivable']?->format() }}</span>
                                </span>
                            @endif
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    </div>

    {{-- Each port call's laytime, in the direction of its contract. --}}
    <section class="surface overflow-hidden" data-calls>
        <header class="border-b border-slate-100 px-5 py-4 sm:px-6">
            <h2 class="flex items-center gap-2.5 text-base font-semibold text-slate-900 sm:text-[17px]"><span class="h-4 w-1 rounded-full bg-gradient-to-b from-brand-500 to-brass-500" aria-hidden="true"></span>{{ __('reports.demurrage.calls_title') }}</h2>
        </header>
        @if ($report['calls'] === [])
            <p class="px-6 py-4 text-sm text-slate-500">{{ __('reports.demurrage.empty_calls') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[44rem] text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-2.5">{{ __('reports.columns.operation') }}</th>
                            <th class="px-3 py-2.5">{{ __('reports.columns.port') }}</th>
                            <th class="px-3 py-2.5">{{ __('reports.columns.direction') }}</th>
                            <th class="px-3 py-2.5">{{ __('reports.columns.ended') }}</th>
                            <th class="px-3 py-2.5 text-right">{{ __('reports.columns.demurrage_hours') }}</th>
                            <th class="px-3 py-2.5 text-right">{{ __('reports.columns.despatch_hours') }}</th>
                            @if ($canSeeMoney)
                                <th class="px-3 py-2.5 text-right">{{ __('reports.columns.demurrage') }}</th>
                                <th class="px-5 py-2.5 text-right">{{ __('reports.columns.despatch') }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($report['calls'] as $call)
                            @php
                                $calculation = $call['calculation'];
                            @endphp
                            <tr data-call="{{ $calculation->operation->reference }}">
                                <td class="px-5 py-2.5"><a href="{{ route('operations.laytime.show', $calculation->operation) }}" class="font-semibold text-brand-700 hover:underline">{{ $calculation->operation->reference }}</a><span class="block text-xs text-slate-500">{{ $calculation->operation->vessel?->name }}</span></td>
                                <td class="px-3 py-2.5 text-slate-700">{{ $call['port'] }} <span class="text-xs text-slate-500">· {{ __('sof.port_sides.'.$calculation->port_side->value) }}</span></td>
                                <td class="px-3 py-2.5"><span @class(['rounded-full px-2 py-0.5 text-xs font-medium ring-1 ring-inset', 'bg-emerald-50 text-emerald-700 ring-emerald-200' => $call['weReceive'], 'bg-slate-100 text-slate-700 ring-slate-200' => ! $call['weReceive']])>{{ __($call['weReceive'] ? 'reports.demurrage.we_receive' : 'reports.demurrage.we_pay') }}</span></td>
                                <td class="px-3 py-2.5 whitespace-nowrap text-slate-700">{{ $calculation->ended_at->isoFormat('D MMM YYYY') }}</td>
                                <td class="px-3 py-2.5 text-right tabular-nums text-slate-700">{{ $call['demurrageMinutes'] > 0 ? $hours($call['demurrageMinutes']) : '—' }}</td>
                                <td class="px-3 py-2.5 text-right tabular-nums text-slate-700">{{ $call['despatchMinutes'] > 0 ? $hours($call['despatchMinutes']) : '—' }}</td>
                                @if ($canSeeMoney)
                                    <td @class(['px-3 py-2.5 text-right font-semibold tabular-nums', 'text-slate-400' => $call['demurrage'] === null, 'text-emerald-700' => $call['demurrage'] !== null && $call['weReceive'], 'text-red-600' => $call['demurrage'] !== null && ! $call['weReceive']])>{{ $call['demurrage']?->format() ?? '—' }}</td>
                                    <td class="px-5 py-2.5 text-right tabular-nums text-slate-700">{{ $call['despatch']?->format() ?? '—' }}</td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    {{-- From what we found to what came back. --}}
    <div class="grid items-start gap-5 xl:grid-cols-3 [&>*]:min-w-0">
        <x-card :title="__('reports.demurrage.funnel_title')" :description="__('reports.demurrage.funnel_help')" class="xl:col-span-2" data-funnel>
            @if ($receivable['count'] === 0)
                <p class="text-sm text-slate-500">{{ __('reports.demurrage.empty_claims') }}</p>
            @else
                @if ($canSeeMoney)
                    @php
                        $steps = ['detected' => 'from-slate-500 to-slate-400', 'claimed' => 'from-brand-600 to-brand-400', 'agreed' => 'from-violet-600 to-violet-400', 'recovered' => 'from-emerald-600 to-emerald-400'];
                        $top = collect(array_keys($steps))->map(fn ($k) => $receivable[$k]?->amount ?? BigDecimal::zero())->reduce(fn ($c, $v) => BigDecimal::max($c, $v), BigDecimal::zero());
                    @endphp
                    <ul class="space-y-3">
                        @foreach ($steps as $step => $gradient)
                            @php
                                $amount = $receivable[$step];
                            @endphp
                            <li class="grid grid-cols-[1fr_auto] gap-y-1.5 sm:grid-cols-[minmax(0,8rem)_1fr_7rem] items-center gap-3 text-sm" data-step="{{ $step }}">
                                <span class="font-medium text-slate-700">{{ __('reports.demurrage.'.$step) }}</span>
                                <span class="order-last col-span-2 h-7 overflow-hidden rounded-lg bg-slate-100 sm:order-none sm:col-span-1">
                                    <span class="block h-full rounded-lg bg-gradient-to-r {{ $gradient }}" style="width: {{ $top->isPositive() && $amount ? max(2, (int) (string) $amount->amount->multipliedBy(100)->dividedBy($top, 0, Brick\Math\RoundingMode::HalfUp)) : 0 }}%"></span>
                                </span>
                                <span class="text-right font-semibold tabular-nums text-slate-900">{{ $amount?->format() }}</span>
                            </li>
                        @endforeach
                    </ul>
                @endif
                <dl class="mt-5 grid grid-cols-2 gap-4 border-t border-slate-100 pt-4 text-sm sm:grid-cols-4">
                    <div><dt class="field-label">{{ __('reports.demurrage.open_claims') }}</dt><dd class="mt-0.5 text-lg font-semibold text-slate-900">{{ $receivable['open'] }} / {{ $receivable['count'] }}</dd></div>
                    <div><dt class="field-label">{{ __('reports.demurrage.written_off') }}</dt><dd class="mt-0.5 text-lg font-semibold text-slate-900">{{ $receivable['writtenOffCount'] }}</dd>@if ($canSeeMoney)<dd class="text-xs text-slate-500">{{ $receivable['writtenOff']?->format() }}</dd>@endif</div>
                    <div><dt class="field-label">{{ __('reports.demurrage.time_barred') }}</dt><dd @class(['mt-0.5 text-lg font-semibold', 'text-red-600' => $receivable['timeBarredCount'] > 0, 'text-slate-900' => $receivable['timeBarredCount'] === 0])>{{ $receivable['timeBarredCount'] }}</dd>@if ($canSeeMoney)<dd class="text-xs text-slate-500">{{ $receivable['timeBarred']?->format() }}</dd>@endif</div>
                    <div><dt class="field-label">{{ __('reports.demurrage.avg_days') }}</dt><dd class="mt-0.5 text-lg font-semibold text-slate-900">{{ $receivable['averageDays'] !== null ? __('reports.demurrage.days', ['days' => $receivable['averageDays']]) : '—' }}</dd></div>
                </dl>
            @endif
        </x-card>

        <div class="space-y-5">
            <x-card :title="__('reports.demurrage.payable_title')" :description="__('reports.demurrage.payable_help')" data-payable>
                <dl class="grid grid-cols-2 gap-4 text-sm">
                    <div><dt class="field-label">{{ __('reports.demurrage.claims_count') }}</dt><dd class="mt-0.5 text-lg font-semibold text-slate-900">{{ $payable['count'] }}</dd></div>
                    <div><dt class="field-label">{{ __('reports.demurrage.open_claims') }}</dt><dd class="mt-0.5 text-lg font-semibold text-slate-900">{{ $payable['open'] }}</dd></div>
                    @if ($canSeeMoney)
                        <div><dt class="field-label">{{ __('reports.demurrage.claimed') }}</dt><dd class="mt-0.5 font-semibold tabular-nums text-slate-900">{{ $payable['claimed']?->format() }}</dd></div>
                        <div><dt class="field-label">{{ __('reports.demurrage.agreed') }}</dt><dd class="mt-0.5 font-semibold tabular-nums text-slate-900">{{ $payable['agreed']?->format() }}</dd></div>
                    @endif
                </dl>
            </x-card>

            <x-card :title="__('reports.demurrage.by_type_title')" data-by-type>
                @if ($report['byType'] === [])
                    <p class="text-sm text-slate-500">{{ __('reports.demurrage.empty_claims') }}</p>
                @else
                    <ul class="divide-y divide-slate-100 text-sm">
                        @foreach ($report['byType'] as $row)
                            <li class="flex items-center justify-between gap-3 py-2.5">
                                <span class="min-w-0"><span class="block truncate font-medium text-slate-800">{{ $row['type']->label() }}</span><span class="text-xs text-slate-500">{{ $row['count'] }}</span></span>
                                @if ($canSeeMoney)
                                    <span class="text-right text-xs"><span class="block tabular-nums text-slate-600">{{ $row['claimed']?->format() }}</span><span class="block font-semibold tabular-nums text-emerald-700">{{ $row['recovered']?->format() }}</span></span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>
    </div>

    @if ($canSeeMoney && $report['unconverted'] > 0)
        <p class="text-xs text-slate-500">{{ trans_choice('reports.unconverted_count', $report['unconverted'], ['count' => $report['unconverted']]) }}</p>
    @endif
</x-layouts.app>
