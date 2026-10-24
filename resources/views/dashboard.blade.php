@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
@inject('time', 'App\Domain\Time\Services\DisplayTime')
@php
    // Only links the reader may follow: a figure stays visible, but it is a door only when it opens.
    $canExceptions = $user->can(App\Domain\Identity\Enums\Permission::ReconciliationView->value);
    $canCases = $user->can(App\Domain\Identity\Enums\Permission::CasesView->value);
    $canInvoices = $user->can(App\Domain\Identity\Enums\Permission::FinanceView->value);

    // A change against the window before this one, or an honest word when there is nothing to compare.
    $change = function ($value): string {
        if ($value === null) {
            return '<span class="stat-note">'.e(__('dashboard.pulse.no_comparison')).'</span>';
        }
        $tone = $value->isPositive() ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : ($value->isNegative() ? 'bg-red-50 text-red-700 ring-red-200' : 'bg-slate-50 text-slate-600 ring-slate-200');
        $arrow = $value->isPositive() ? '↑' : ($value->isNegative() ? '↓' : '→');

        return '<span class="stat-note flex flex-wrap items-center gap-1.5"><span class="rounded-full px-1.5 py-0.5 text-[11px] font-semibold ring-1 ring-inset '.$tone.'">'
            .$arrow.' '.($value->isPositive() ? '+' : '').e((string) $value).' %</span> '.e(__('dashboard.pulse.vs_previous')).'</span>';
    };
    $severityTone = [
        'critical' => 'bg-red-600',
        'high' => 'bg-orange-500',
        'medium' => 'bg-amber-400',
        'low' => 'bg-sky-400',
    ];
    $statusTone = fn (App\Domain\Operation\Enums\OperationStatus $status): string => match ($status) {
        App\Domain\Operation\Enums\OperationStatus::Discharging => 'bg-brand-50 text-brand-700 ring-brand-200',
        App\Domain\Operation\Enums\OperationStatus::Arrived, App\Domain\Operation\Enums\OperationStatus::Berthed => 'bg-sky-50 text-sky-700 ring-sky-200',
        App\Domain\Operation\Enums\OperationStatus::Nominated => 'bg-violet-50 text-violet-700 ring-violet-200',
        default => 'bg-slate-100 text-slate-700 ring-slate-200',
    };
@endphp
<x-layouts.app :title="__('dashboard.title')">
    {{-- The owner's first sight of the company: who they are, the window they are reading, and four live
         figures that say whether today needs them. --}}
    <section class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-navy-900 via-brand-800 to-brand-600 px-5 py-6 text-white shadow-lift sm:px-8 sm:py-8">
        <div class="pointer-events-none absolute -right-24 -top-24 h-72 w-72 rounded-full bg-brass-500/25 blur-3xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -bottom-32 left-1/3 h-72 w-72 rounded-full bg-brand-400/30 blur-3xl" aria-hidden="true"></div>
        <svg class="pointer-events-none absolute inset-x-0 bottom-0 h-24 w-full text-white/[0.06]" viewBox="0 0 1200 120" preserveAspectRatio="none" aria-hidden="true"><path fill="currentColor" d="M0 60c150 40 300 40 450 0s300-40 450 0 300 40 300 0v60H0Z"/><path fill="currentColor" d="M0 85c150 30 300 30 450 0s300-30 450 0 300 30 300 0v35H0Z"/></svg>

        <div class="relative flex flex-col gap-6 lg:flex-row lg:items-start lg:justify-between">
            <div class="min-w-0">
                <p class="text-xs font-semibold uppercase tracking-[0.12em] text-brass-300">{{ $company->name }}</p>
                <h2 class="mt-1.5 text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('dashboard.greeting', ['name' => $user->name]) }}</h2>
                <p class="mt-2 max-w-2xl text-sm leading-relaxed text-white/75">{{ __('dashboard.subtitle') }}</p>
                @if ($pulse)
                    <p class="mt-3 inline-flex items-center gap-1.5 rounded-full bg-white/10 px-3 py-1 text-xs font-medium text-white/90 ring-1 ring-white/15">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.75 2a.75.75 0 0 1 .75.75V4h7V2.75a.75.75 0 0 1 1.5 0V4h.25A2.75 2.75 0 0 1 18 6.75v8.5A2.75 2.75 0 0 1 15.25 18H4.75A2.75 2.75 0 0 1 2 15.25v-8.5A2.75 2.75 0 0 1 4.75 4H5V2.75A.75.75 0 0 1 5.75 2Zm-1 5.5c-.69 0-1.25.56-1.25 1.25v6.5c0 .69.56 1.25 1.25 1.25h10.5c.69 0 1.25-.56 1.25-1.25v-6.5c0-.69-.56-1.25-1.25-1.25H4.75Z" clip-rule="evenodd"/></svg>
                        {{ __('dashboard.period_range', ['from' => $pulse->from->isoFormat('D MMM YYYY'), 'to' => $pulse->to->isoFormat('D MMM YYYY')]) }}
                    </p>
                @endif
            </div>

            @if ($pulse)
                {{-- One segmented control rather than four buttons: the window is a choice, not an action. --}}
                <div class="grid w-full shrink-0 grid-cols-4 self-start rounded-xl bg-white/10 p-1 ring-1 ring-white/15 backdrop-blur sm:inline-flex sm:w-auto" data-period="{{ $period->value }}">
                    @foreach ($periods as $value => $label)
                        <a href="{{ route('dashboard', ['period' => $value]) }}" @class([
                            'inline-flex min-h-9 items-center justify-center rounded-lg px-1.5 text-center text-xs font-medium leading-tight transition-colors sm:px-3 sm:text-sm',
                            'bg-white text-brand-700 shadow-sm' => $value === $period->value,
                            'text-white/80 hover:bg-white/10 hover:text-white' => $value !== $period->value,
                        ]) @if ($value === $period->value) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </div>
            @endif
        </div>

        @if ($pulse)
            <p class="relative mt-7 flex items-center gap-2 text-[11px] font-semibold uppercase tracking-[0.12em] text-white/60">
                <span class="relative flex h-2 w-2"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span><span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-400"></span></span>
                {{ __('dashboard.hero.live') }}
            </p>
            <div class="relative mt-3 grid grid-cols-2 gap-3 lg:grid-cols-4">
                @foreach (array_filter([
                    ['under_way', $pulse->active, route('operations.index'), 'text-white'],
                    ['exceptions', $pulse->openExceptions, $canExceptions ? route('anomalies.index') : null, $pulse->openExceptions > 0 ? 'text-amber-300' : 'text-white'],
                    ['time_bars', $pulse->timeBarsAtRisk, $canCases ? route('cases.index') : null, $pulse->timeBarsAtRisk > 0 ? 'text-rose-300' : 'text-white'],
                    $canSeeMoney && $portfolio ? ['demurrage', $portfolio->demurrageExposure->format(), route('operations.index'), $portfolio->demurrageExposure->amount->isPositive() ? 'text-amber-300' : 'text-white'] : null,
                ]) as [$key, $figure, $url, $tone])
                    <{{ $url ? 'a' : 'div' }} @if ($url) href="{{ $url }}" @endif class="group rounded-2xl bg-white/[0.08] px-4 py-3.5 ring-1 ring-white/10 backdrop-blur transition-colors {{ $url ? 'hover:bg-white/[0.14]' : '' }}">
                        <p class="text-xs font-medium text-white/70">{{ __('dashboard.hero.'.$key) }}</p>
                        <p class="mt-1 truncate text-xl font-semibold tabular-nums tracking-tight sm:text-2xl {{ $tone }}">{{ $figure }}</p>
                    </{{ $url ? 'a' : 'div' }}>
                @endforeach
            </div>
        @endif
    </section>

    {{-- What needs somebody, said plainly and only when there is something to say. --}}
    @if (! $user->hasConfirmedTwoFactor() || ($operationsAttention ?? 0) > 0)
        <div class="grid gap-3 {{ ! $user->hasConfirmedTwoFactor() && ($operationsAttention ?? 0) > 0 ? 'lg:grid-cols-2' : '' }}">
            @if (($operationsAttention ?? 0) > 0)
                <div class="flex items-center gap-3 rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-amber-100 text-amber-700" aria-hidden="true">
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495ZM10 5a.75.75 0 0 1 .75.75v3.5a.75.75 0 0 1-1.5 0v-3.5A.75.75 0 0 1 10 5Zm0 9a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"/></svg>
                    </span>
                    <p class="min-w-0 flex-1 text-sm font-medium text-amber-900">{{ trans_choice('operations.attention_banner', $operationsAttention, ['count' => $operationsAttention]) }}</p>
                    <x-button variant="secondary" :href="route('operations.index', ['attention' => 1])">{{ __('operations.show_attention') }}</x-button>
                </div>
            @endif
            @unless ($user->hasConfirmedTwoFactor())
                <div class="flex items-center gap-3 rounded-2xl border border-sky-200 bg-sky-50 px-4 py-3">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-sky-100 text-sky-700" aria-hidden="true">
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd"/></svg>
                    </span>
                    <p class="min-w-0 flex-1 text-sm text-sky-900">{{ __('dashboard.attention.two_factor') }}</p>
                    <x-button variant="secondary" :href="route('account.profile').'#two-factor'">{{ __('dashboard.attention.two_factor_action') }}</x-button>
                </div>
            @endunless
        </div>
    @elseif ($operationsAttention !== null && ($openOperations ?? 0) > 0)
        <p class="text-sm text-slate-500">{{ __('operations.attention_none') }}</p>
    @endif

    @if ($pulse)
        {{-- The work of the window: what finished, what is moving, what reached the site. --}}
        <section aria-labelledby="pulse-title" class="space-y-3">
            <h2 id="pulse-title" class="text-sm font-semibold text-slate-700">{{ __('dashboard.sections.work') }}</h2>
            <dl class="stat-band">
                <x-stat :label="__('dashboard.pulse.completed')" :value="$pulse->completed" icon="check" accent="emerald" data-pulse="completed">
                    {!! $change($pulse->completedChange()) !!}
                </x-stat>

                <x-stat :label="__('dashboard.pulse.active')" :value="$pulse->active" icon="ship" accent="brand"
                        :note="__('dashboard.pulse.upcoming', ['count' => $pulse->upcoming])"
                        :href="route('operations.index')" data-pulse="active" />

                <x-stat :label="__('dashboard.pulse.delivered')" :value="$quantities->format($pulse->delivered, scale: 0)" icon="scale" accent="cyan" data-pulse="delivered">
                    {!! $change($pulse->deliveredChange()) !!}
                </x-stat>

                <x-stat :label="__('dashboard.pulse.trips')" :value="number_format($pulse->trips)" icon="truck" accent="violet" data-pulse="trips">
                    {!! $change($pulse->tripsChange()) !!}
                </x-stat>
            </dl>
        </section>

        {{-- Where the money stands — only for a reader allowed to see money. --}}
        @if ($pulse->showsMoney && $portfolio)
            <section aria-labelledby="money-title" class="space-y-3">
                <h2 id="money-title" class="text-sm font-semibold text-slate-700">{{ __('dashboard.sections.money') }}</h2>
                <dl class="stat-band lg:grid-cols-5">
                    <x-stat :label="__('dashboard.watch.result')" :value="$pulse->result->format()" :tone="$pulse->result->amount->isNegative() ? 'critical' : ($pulse->result->amount->isPositive() ? 'positive' : null)" icon="chart" accent="emerald" data-pulse="result"
                            :note="__('dashboard.money.result_note', ['count' => $pulse->completed])" />
                    <x-stat :label="__('dashboard.money.finished_90')" :value="$portfolio->completedResult->format()" :tone="$portfolio->completedResult->amount->isNegative() ? 'critical' : null" icon="banknotes" accent="brand"
                            :note="trans_choice('dashboard.money.finished_90_note', count($portfolio->completed), ['count' => count($portfolio->completed)])" />
                    <x-stat :label="__('dashboard.watch.claimed')" :value="$portfolio->claimedReceivable->format()" icon="scales" accent="violet" data-pulse="claimed"
                            :note="__('dashboard.money.recovered_note', ['amount' => $portfolio->recovered->format()])" :href="route('cases.index')" />
                    <x-stat :label="__('dashboard.money.demurrage')" :value="$portfolio->demurrageExposure->format()" :tone="$portfolio->demurrageExposure->amount->isPositive() ? 'warning' : null" icon="clock" accent="amber"
                            :note="trans_choice('dashboard.money.demurrage_note', count($portfolio->onDemurrage), ['count' => count($portfolio->onDemurrage)])" />
                    <x-stat :label="__('dashboard.watch.invoiced')" :value="$pulse->invoicedWaiting->format()" icon="document" accent="rose" data-pulse="invoiced" :href="route('invoices.index')"
                            :note="trans_choice('dashboard.money.awaiting_note', $pulse->invoicesWaiting, ['count' => $pulse->invoicesWaiting, 'over' => $portfolio->overbilledInvoices])" />
                </dl>
            </section>
        @endif

        <div class="grid items-start gap-5 xl:grid-cols-3 [&>*]:min-w-0">
            {{-- Twelve months: the shape of the year, not just this window. Three readings of the same months. --}}
            <x-card :title="__('dashboard.chart.title')" :description="__('dashboard.chart.help')" class="xl:col-span-2"
                    x-data="{ view: 'delivered' }">
                @if ($pulse->hasSeries())
                    <div class="-mt-1 mb-5 inline-flex rounded-lg bg-slate-100 p-1 text-sm" role="tablist">
                        @foreach (array_filter(['delivered' => __('dashboard.chart.tab_delivered'), 'trips' => __('dashboard.chart.tab_trips'), 'result' => $pulse->showsMoney ? __('dashboard.chart.tab_result') : null]) as $key => $label)
                            <button type="button" role="tab" class="rounded-md px-3 py-1.5 font-medium transition-colors"
                                    :class="view === '{{ $key }}' ? 'bg-white text-brand-700 shadow-sm' : 'text-slate-600 hover:text-slate-900'"
                                    :aria-selected="(view === '{{ $key }}').toString()" @click="view = '{{ $key }}'">{{ $label }}</button>
                        @endforeach
                    </div>

                    @php
                        $peakTrips = max(1, ...array_column($chart, 'trips'));
                    @endphp
                    <div class="relative">
                        {{-- Quiet guide lines at quarters of the tallest month. --}}
                        <div class="pointer-events-none absolute inset-x-0 top-0 h-48" aria-hidden="true">
                            @foreach ([0, 25, 50, 75] as $line)
                                <div class="absolute inset-x-0 border-t border-dashed border-slate-200" style="top: {{ $line }}%"></div>
                            @endforeach
                            <div class="absolute inset-x-0 bottom-0 border-t border-slate-300"></div>
                        </div>

                        {{-- Delivered tonnage, with the operations finished each month above the bar. --}}
                        <div x-show="view === 'delivered'" class="relative flex h-48 items-end gap-1.5 sm:gap-2.5" role="img" aria-label="{{ __('dashboard.chart.title') }}">
                            @foreach ($chart as $bar)
                                <div class="group relative flex h-full flex-1 flex-col items-center justify-end gap-1" data-chart-month="{{ $bar['label'] }}" title="{{ $bar['label'] }} · {{ $bar['delivered'] }} · {{ __('dashboard.chart.completed', ['count' => $bar['completed']]) }}">
                                    @if ($bar['completed'] > 0)
                                        <span class="rounded-full bg-brass-50 px-1.5 text-[10px] font-bold text-brass-700 ring-1 ring-brass-100">{{ $bar['completed'] }}</span>
                                    @endif
                                    <div class="w-full max-w-10 rounded-t-md bg-gradient-to-t from-brand-600 to-brand-400 transition-opacity group-hover:opacity-80" style="height: {{ $bar['height'] }}%"></div>
                                </div>
                            @endforeach
                        </div>

                        <div x-cloak x-show="view === 'trips'" class="relative flex h-48 items-end gap-1.5 sm:gap-2.5" role="img" aria-label="{{ __('dashboard.chart.tab_trips') }}">
                            @foreach ($chart as $bar)
                                <div class="group flex h-full flex-1 flex-col items-center justify-end gap-1" title="{{ $bar['label'] }} · {{ number_format($bar['trips']) }}">
                                    @if ($bar['trips'] > 0)<span class="text-[10px] font-semibold text-slate-500">{{ number_format($bar['trips']) }}</span>@endif
                                    <div class="w-full max-w-10 rounded-t-md bg-gradient-to-t from-sky-600 to-sky-400 group-hover:opacity-80" style="height: {{ $bar['trips'] > 0 ? max(4, (int) round($bar['trips'] * 100 / $peakTrips)) : 0 }}%"></div>
                                </div>
                            @endforeach
                        </div>

                        @if ($pulse->showsMoney)
                            {{-- Result: a gain rises from the middle line, a loss falls below it. --}}
                            <div x-cloak x-show="view === 'result'" class="relative flex h-48 gap-1.5 bg-white sm:gap-2.5" role="img" aria-label="{{ __('dashboard.chart.tab_result') }}">
                                <div class="pointer-events-none absolute inset-x-0 top-1/2 border-t border-slate-400" aria-hidden="true"></div>
                                @foreach ($chart as $bar)
                                    <div class="group flex h-full flex-1 flex-col items-center" title="{{ $bar['label'] }} · {{ $bar['result'] ?? '—' }}">
                                        <div class="flex h-1/2 w-full items-end justify-center">
                                            @if (! $bar['loss'] && $bar['resultHeight'] > 0)
                                                <div class="w-full max-w-10 rounded-t-md bg-gradient-to-t from-emerald-600 to-emerald-400" style="height: {{ $bar['resultHeight'] }}%"></div>
                                            @endif
                                        </div>
                                        <div class="flex h-1/2 w-full items-start justify-center">
                                            @if ($bar['loss'] && $bar['resultHeight'] > 0)
                                                <div class="w-full max-w-10 rounded-b-md bg-gradient-to-b from-red-600 to-red-400" style="height: {{ $bar['resultHeight'] }}%"></div>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        @endif

                        <div class="mt-2 flex gap-1.5 sm:gap-2.5" aria-hidden="true">
                            @foreach ($chart as $bar)
                                <span class="flex-1 text-center text-[11px] font-medium text-slate-400">{{ $bar['label'] }}</span>
                            @endforeach
                        </div>
                    </div>

                    <p class="mt-4 text-xs text-slate-500" x-show="view === 'delivered'">{{ __('dashboard.chart.legend') }}</p>
                    <p class="mt-4 text-xs text-slate-500" x-cloak x-show="view === 'trips'">{{ __('dashboard.chart.trips_legend') }}</p>
                    <p class="mt-4 text-xs text-slate-500" x-cloak x-show="view === 'result'">{{ __('dashboard.chart.result_legend') }}</p>
                @else
                    <p class="text-sm text-slate-500">{{ __('dashboard.chart.empty') }}</p>
                @endif
            </x-card>

            {{-- What is open right now, and how serious it is. --}}
            <x-card :title="__('dashboard.watch.title')">
                <ul class="-mx-2 text-sm">
                    @foreach ([
                        ['exceptions', __('dashboard.watch.exceptions'), $canExceptions ? route('anomalies.index') : null, $pulse->openExceptions, $pulse->openExceptions > 0 ? 'bg-amber-100 text-amber-800' : null],
                        ['claims', __('dashboard.watch.claims'), $canCases ? route('cases.index') : null, $pulse->openClaims, null],
                        ['time-bars', __('dashboard.watch.time_bars'), $canCases ? route('cases.index') : null, $pulse->timeBarsAtRisk, $pulse->timeBarsAtRisk > 0 ? 'bg-red-100 text-red-700' : null],
                        ['invoices', __('dashboard.watch.invoices'), $canInvoices ? route('invoices.index') : null, $pulse->invoicesWaiting, null],
                    ] as [$key, $label, $url, $count, $tone])
                        <li>
                            <{{ $url ? 'a' : 'div' }} @class(['flex min-h-11 items-center justify-between gap-3 rounded-lg px-2 text-slate-700', 'transition-colors hover:bg-slate-50 hover:text-slate-900' => $url]) @if ($url) href="{{ $url }}" @endif>
                                {{ $label }}
                                <span class="min-w-7 rounded-full px-2 py-0.5 text-center text-xs font-semibold tabular-nums {{ $tone ?? 'bg-slate-100 text-slate-600' }}" data-pulse="{{ $key }}">{{ $count }}</span>
                            </{{ $url ? 'a' : 'div' }}>
                        </li>
                    @endforeach
                </ul>

                @if ($portfolio && $portfolio->exceptionsBySeverity !== [])
                    @php
                        $severityTotal = array_sum($portfolio->exceptionsBySeverity);
                    @endphp
                    <div class="mt-4 border-t border-slate-100 pt-4">
                        <p class="field-label">{{ __('dashboard.risk.by_severity') }}</p>
                        <div class="mt-2 flex h-2.5 overflow-hidden rounded-full bg-slate-100">
                            @foreach (array_reverse(App\Domain\Anomaly\Enums\AnomalySeverity::cases()) as $severity)
                                @if (($portfolio->exceptionsBySeverity[$severity->value] ?? 0) > 0)
                                    <div class="{{ $severityTone[$severity->value] }}" style="width: {{ round($portfolio->exceptionsBySeverity[$severity->value] * 100 / $severityTotal, 1) }}%"></div>
                                @endif
                            @endforeach
                        </div>
                        <ul class="mt-2.5 flex flex-wrap gap-x-4 gap-y-1 text-xs text-slate-600">
                            @foreach (array_reverse(App\Domain\Anomaly\Enums\AnomalySeverity::cases()) as $severity)
                                @if (($portfolio->exceptionsBySeverity[$severity->value] ?? 0) > 0)
                                    <li class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-full {{ $severityTone[$severity->value] }}"></span>{{ $severity->label() }} <span class="font-semibold text-slate-800">{{ $portfolio->exceptionsBySeverity[$severity->value] }}</span></li>
                                @endif
                            @endforeach
                        </ul>
                    </div>
                @endif

                @foreach ($pulse->gaps as $gap)
                    <p class="mt-3 text-xs text-slate-500">{{ __($gap, ['count' => 1]) }}</p>
                @endforeach
            </x-card>
        </div>
    @elseif ($operationsAttention === null)
        <x-card><p class="text-sm text-slate-500">{{ __('dashboard.attention.none') }}</p></x-card>
    @endif

    {{-- The board: every ship under way with how far she has come, then the ones waiting to start. --}}
    @if ($board !== [])
        <section class="surface overflow-hidden" aria-labelledby="board-title" data-dashboard-board>
            <header class="flex flex-wrap items-end justify-between gap-3 border-b border-slate-100 px-5 py-4 sm:px-6">
                <div>
                    <h2 id="board-title" class="text-base font-semibold text-slate-900 sm:text-[17px]">{{ __('dashboard.board.title') }}</h2>
                    <p class="mt-1 max-w-3xl text-sm text-slate-500">{{ __('dashboard.board.help') }}</p>
                </div>
                <x-button variant="secondary" :href="route('operations.index')">{{ __('dashboard.board.all') }}</x-button>
            </header>

            @php
                $boardCols = 'lg:grid-cols-[minmax(0,2.2fr)_minmax(0,1fr)_minmax(0,1.6fr)_minmax(0,1.1fr)_5rem_minmax(0,1fr)]';
            @endphp
            <div class="hidden gap-4 bg-slate-50 px-6 py-2.5 text-xs font-semibold uppercase tracking-wide text-slate-500 lg:grid {{ $boardCols }}">
                <span>{{ __('dashboard.board.operation') }}</span>
                <span>{{ __('operations.fields.status') }}</span>
                <span>{{ __('dashboard.board.progress') }}</span>
                <span>{{ __('dashboard.board.completion') }}</span>
                <span class="text-right">{{ __('dashboard.board.exceptions') }}</span>
                <span class="text-right">{{ $canSeeMoney ? __('dashboard.board.demurrage') : '' }}</span>
            </div>
            <ul class="divide-y divide-slate-100">
                @foreach ($board as $row)
                    @php
                        $operation = $row['operation'];
                        // Times on the board are read in the discharge port's own clock, as on the operation.
                        $portZone = $operation->dischargePort?->timezone ? new DateTimeZone($operation->dischargePort->timezone) : null;
                    @endphp
                    <li class="px-5 py-4 transition-colors hover:bg-slate-50/70 sm:px-6">
                        <div class="grid gap-3 lg:items-center lg:gap-4 {{ $boardCols }}">
                            <div class="min-w-0">
                                <a href="{{ route('operations.show', $operation) }}" class="font-semibold text-slate-900 hover:text-brand-700">{{ $operation->vessel?->name ?? __('operations.no_vessel') }}</a>
                                <p class="truncate text-xs text-slate-500">
                                    <span class="font-mono">{{ $operation->reference }}</span> · {{ $operation->commodity->name }}
                                    · {{ $operation->loadPort?->unlocode }} → {{ $operation->dischargePort?->unlocode }}
                                </p>
                            </div>
                            <div>
                                <span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $statusTone($operation->status) }}">{{ $operation->status->label() }}</span>
                            </div>
                            <div>
                                @if ($row['progressPct'] !== null)
                                    <div class="flex items-center gap-3">
                                        <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100">
                                            <div @class(['h-full rounded-full', 'bg-amber-500' => $row['behindRate'], 'bg-brand-600' => ! $row['behindRate']]) style="width: {{ min(100, max(0, $row['progressPct']->toFloat())) }}%"></div>
                                        </div>
                                        <span class="w-12 text-right text-sm font-semibold tabular-nums text-slate-800">{{ $row['progressPct']->toScale(0, Brick\Math\RoundingMode::HalfUp) }} %</span>
                                    </div>
                                    @if ($row['behindRate'])<p class="mt-1 text-xs font-medium text-amber-700">{{ __('dashboard.board.behind') }}</p>@endif
                                @else
                                    <span class="text-sm text-slate-400">{{ $row['underWay'] ? '—' : __('dashboard.board.waiting') }}</span>
                                @endif
                            </div>
                            <div class="text-sm text-slate-700">
                                <span class="field-label lg:hidden">{{ __('dashboard.board.completion') }}: </span>
                                @if ($row['estimatedCompletion'])
                                    {{ $time->format($row['estimatedCompletion'], $portZone) }}
                                @elseif ($operation->eta_discharge)
                                    <span class="text-slate-500">{{ __('dashboard.board.eta') }}</span> {{ $time->format($operation->eta_discharge, $portZone) }}
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </div>
                            <div class="lg:text-right">
                                <span class="field-label lg:hidden">{{ __('dashboard.board.exceptions') }}: </span>
                                <{{ $canExceptions ? 'a' : 'span' }} @if ($canExceptions) href="{{ route('operations.anomalies.index', $operation) }}" @endif @class(['inline-flex min-w-7 justify-center rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums', 'bg-amber-100 text-amber-800' => $row['exceptions'] > 0, 'bg-slate-100 text-slate-500' => $row['exceptions'] === 0])>{{ $row['exceptions'] }}</{{ $canExceptions ? 'a' : 'span' }}>
                            </div>
                            <div class="text-sm lg:text-right">
                                @if ($canSeeMoney && $row['demurrage'])
                                    <span class="field-label lg:hidden">{{ __('dashboard.board.demurrage') }}: </span>
                                    <span class="font-semibold tabular-nums text-red-600">{{ $row['demurrage']->format() }}</span>
                                @elseif ($canSeeMoney)
                                    <span class="hidden text-slate-300 lg:inline">—</span>
                                @endif
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif

    @if ($portfolio)
        <div @class(['grid items-start gap-5 [&>*]:min-w-0', 'lg:grid-cols-2' => $canSeeMoney && $canCases])>
            {{-- Deadlines that, once missed, void a claim. --}}
            @if ($canCases)
            <x-card :title="__('dashboard.risk.deadlines')" :description="__('dashboard.risk.deadlines_help')">
                @if ($portfolio->timeBars === [])
                    <p class="text-sm text-slate-500">{{ __('dashboard.risk.no_deadlines') }}</p>
                @else
                    <ul class="-my-2 divide-y divide-slate-100">
                        @foreach (array_slice($portfolio->timeBars, 0, 5) as $bar)
                            <li class="flex items-center gap-3 py-3">
                                <span @class([
                                    'flex h-11 w-11 shrink-0 flex-col items-center justify-center rounded-xl text-center leading-none',
                                    'bg-red-50 text-red-700 ring-1 ring-red-200' => $bar['days'] <= 14,
                                    'bg-slate-50 text-slate-700 ring-1 ring-slate-200' => $bar['days'] > 14,
                                ])>
                                    <span class="text-sm font-bold tabular-nums">{{ abs($bar['days']) }}</span>
                                    <span class="mt-0.5 text-[9px] font-semibold uppercase">{{ __('dashboard.risk.days_short') }}</span>
                                </span>
                                <div class="min-w-0 flex-1">
                                    <a href="{{ route('cases.show', $bar['ulid']) }}" class="block truncate text-sm font-medium text-slate-900 hover:text-brand-700">{{ $bar['reference'] }} · {{ $bar['title'] }}</a>
                                    <p class="text-xs text-slate-500">{{ $bar['days'] < 0 ? __('dashboard.risk.overdue', ['days' => abs($bar['days'])]) : __('dashboard.risk.due', ['date' => $bar['due']->isoFormat('D MMM YYYY')]) }}</p>
                                </div>
                                @if ($canSeeMoney && $bar['amount'])
                                    <span class="text-sm font-semibold tabular-nums text-slate-800">{{ $bar['amount']->format() }}</span>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
            @endif

            @if ($canSeeMoney)
                {{-- What the finished jobs made, so the trend has names attached to it. --}}
                <x-card :title="__('dashboard.finished.title')" :description="__('dashboard.finished.help')">
                    @if ($portfolio->completed === [])
                        <p class="text-sm text-slate-500">{{ __('dashboard.finished.empty') }}</p>
                    @else
                        <div class="-mx-2 overflow-x-auto">
                            <table class="w-full min-w-[26rem] text-left text-sm">
                                <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                    <tr>
                                        <th class="px-2 py-2.5">{{ __('dashboard.board.operation') }}</th>
                                        <th class="px-2 py-2.5 text-right">{{ __('dashboard.finished.revenue') }}</th>
                                        <th class="px-2 py-2.5 text-right">{{ __('dashboard.finished.result') }}</th>
                                        <th class="px-2 py-2.5 text-right">{{ __('dashboard.finished.margin') }}</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @foreach (array_slice($portfolio->completed, 0, 6) as $done)
                                        <tr>
                                            <td class="px-2 py-2.5"><a href="{{ route('operations.show', $done['ulid']) }}" class="font-medium text-brand-700 hover:underline">{{ $done['reference'] }}</a></td>
                                            <td class="px-2 py-2.5 text-right tabular-nums text-slate-700">{{ $done['revenue']->format() }}</td>
                                            <td @class(['px-2 py-2.5 text-right font-semibold tabular-nums', 'text-red-600' => $done['result']->amount->isNegative(), 'text-emerald-700' => ! $done['result']->amount->isNegative()])>{{ $done['result']->format() }}</td>
                                            <td class="px-2 py-2.5 text-right tabular-nums text-slate-700">{{ $done['margin'] !== null ? $done['margin']->toScale(1, Brick\Math\RoundingMode::HalfUp).' %' : '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                </x-card>
            @endif
        </div>
    @endif

    {{-- Where this workspace is set, for the rare moment somebody needs to check. --}}
    <section class="surface flex flex-col gap-4 px-5 py-4 sm:px-6 lg:flex-row lg:items-center lg:justify-between">
        <dl class="grid flex-1 gap-x-6 gap-y-3 sm:grid-cols-2 lg:grid-cols-4">
            <div><dt class="field-label">{{ __('dashboard.company.title') }}</dt><dd class="mt-0.5 text-sm font-medium text-slate-800">{{ $company->name }}</dd></div>
            <div><dt class="field-label">{{ __('dashboard.company.currency') }}</dt><dd class="mt-0.5 text-sm font-medium text-slate-800">{{ $company->reporting_currency }}</dd></div>
            <div><dt class="field-label">{{ __('dashboard.company.timezone') }}</dt><dd class="mt-0.5 text-sm font-medium text-slate-800">{{ $company->default_timezone }}</dd></div>
            <div><dt class="field-label">{{ __('dashboard.company.units') }}</dt><dd class="mt-0.5 text-sm font-medium text-slate-800">{{ $company->mass_unit->label() }} · {{ $company->volume_unit->label() }}</dd></div>
        </dl>
        @can(App\Domain\Identity\Enums\Permission::CompanySettingsManage->value)
            <x-button variant="secondary" :href="route('settings.company.edit')">{{ __('ui.nav.company') }}</x-button>
        @endcan
    </section>
</x-layouts.app>
