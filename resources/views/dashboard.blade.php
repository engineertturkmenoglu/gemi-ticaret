@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
<x-layouts.app :title="__('dashboard.title')">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
        <div>
            <p class="eyebrow">{{ $company->name }}</p>
            <h2 class="mt-1 text-2xl font-semibold text-slate-900">{{ __('dashboard.greeting', ['name' => $user->name]) }}</h2>
            @if ($pulse)
                <p class="mt-1 text-sm text-slate-500">{{ __('dashboard.period_range', ['from' => $pulse->from->isoFormat('D MMM YYYY'), 'to' => $pulse->to->isoFormat('D MMM YYYY')]) }}</p>
            @endif
        </div>

        @if ($pulse)
            {{-- The window the owner is asking about. --}}
            <div class="-mx-1 overflow-x-auto pb-1">
                <ul class="flex min-w-max gap-1 px-1" data-period="{{ $period->value }}">
                    @foreach ($periods as $value => $label)
                        <li>
                            <a href="{{ route('dashboard', ['period' => $value]) }}" @class([
                                'inline-flex min-h-11 items-center rounded-lg border px-3 text-sm font-medium',
                                'border-slate-900 bg-slate-900 text-white' => $value === $period->value,
                                'border-slate-200 bg-white text-slate-700 hover:border-slate-300' => $value !== $period->value,
                            ]) @if ($value === $period->value) aria-current="page" @endif>{{ $label }}</a>
                        </li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>

    @if ($pulse)
        {{-- What the company did in the window, and what it is carrying now. --}}
        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-900/[0.03]">
                <dt class="text-xs text-slate-500">{{ __('dashboard.pulse.completed') }}</dt>
                <dd class="mt-1 font-serif text-3xl font-semibold text-slate-900" data-pulse="completed">{{ $pulse->completed }}</dd>
                <dd class="text-xs text-slate-500">
                    @if ($pulse->completedChange() !== null)
                        <span @class(['font-medium', 'text-emerald-700' => $pulse->completedChange()->isPositive(), 'text-red-700' => $pulse->completedChange()->isNegative()])>{{ $pulse->completedChange()->isPositive() ? '+' : '' }}{{ $pulse->completedChange() }} %</span>
                        {{ __('dashboard.pulse.vs_previous') }}
                    @else
                        {{ __('dashboard.pulse.no_comparison') }}
                    @endif
                </dd>
            </div>

            <a href="{{ route('operations.index') }}" class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-900/[0.03] transition-colors hover:border-slate-300">
                <dt class="text-xs text-slate-500">{{ __('dashboard.pulse.active') }}</dt>
                <dd class="mt-1 font-serif text-3xl font-semibold text-slate-900" data-pulse="active">{{ $pulse->active }}</dd>
                <dd class="text-xs text-slate-500">{{ __('dashboard.pulse.upcoming', ['count' => $pulse->upcoming]) }}</dd>
            </a>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-900/[0.03]">
                <dt class="text-xs text-slate-500">{{ __('dashboard.pulse.delivered') }}</dt>
                <dd class="mt-1 font-serif text-3xl font-semibold text-slate-900" data-pulse="delivered">{{ $quantities->format($pulse->delivered, scale: 0) }}</dd>
                <dd class="text-xs text-slate-500">
                    @if ($pulse->deliveredChange() !== null)
                        <span @class(['font-medium', 'text-emerald-700' => $pulse->deliveredChange()->isPositive(), 'text-red-700' => $pulse->deliveredChange()->isNegative()])>{{ $pulse->deliveredChange()->isPositive() ? '+' : '' }}{{ $pulse->deliveredChange() }} %</span>
                        {{ __('dashboard.pulse.vs_previous') }}
                    @else
                        {{ __('dashboard.pulse.no_comparison') }}
                    @endif
                </dd>
            </div>

            <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-900/[0.03]">
                <dt class="text-xs text-slate-500">{{ __('dashboard.pulse.trips') }}</dt>
                <dd class="mt-1 font-serif text-3xl font-semibold text-slate-900" data-pulse="trips">{{ number_format($pulse->trips) }}</dd>
                <dd class="text-xs text-slate-500">
                    @if ($pulse->tripsChange() !== null)
                        <span @class(['font-medium', 'text-emerald-700' => $pulse->tripsChange()->isPositive(), 'text-red-700' => $pulse->tripsChange()->isNegative()])>{{ $pulse->tripsChange()->isPositive() ? '+' : '' }}{{ $pulse->tripsChange() }} %</span>
                        {{ __('dashboard.pulse.vs_previous') }}
                    @else
                        {{ __('dashboard.pulse.no_comparison') }}
                    @endif
                </dd>
            </div>
        </dl>

        <div class="grid gap-6 lg:grid-cols-3">
            {{-- Twelve months of delivered cargo: the shape of the year, not just this window. --}}
            <x-card :title="__('dashboard.chart.title')" :description="__('dashboard.chart.help')" class="lg:col-span-2">
                @if ($pulse->hasSeries())
                    <div class="flex h-44 items-end gap-1.5" role="img" aria-label="{{ __('dashboard.chart.title') }}">
                        @foreach ($chart as $bar)
                            <div class="flex h-full flex-1 flex-col items-center justify-end gap-1" data-chart-month="{{ $bar['label'] }}" title="{{ $bar['label'] }} · {{ $bar['delivered'] }} · {{ __('dashboard.chart.completed', ['count' => $bar['completed']]) }}">
                                @if ($bar['completed'] > 0)
                                    <span class="text-[10px] font-semibold text-brass-700">{{ $bar['completed'] }}</span>
                                @endif
                                <div class="w-full rounded-t bg-brand-600/85" style="height: {{ $bar['height'] }}%"></div>
                                <span class="text-[10px] text-slate-500">{{ $bar['label'] }}</span>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-3 text-xs text-slate-500">{{ __('dashboard.chart.legend') }}</p>
                @else
                    <p class="text-sm text-slate-500">{{ __('dashboard.chart.empty') }}</p>
                @endif
            </x-card>

            <x-card :title="__('dashboard.watch.title')">
                <ul class="space-y-2 text-sm">
                    <li>
                        <a class="-mx-2 flex min-h-11 items-center justify-between gap-3 rounded-lg px-2 text-slate-700 hover:bg-slate-50" href="{{ route('anomalies.index') }}">
                            {{ __('dashboard.watch.exceptions') }}
                            <span @class(['rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums', 'bg-amber-100 text-amber-900' => $pulse->openExceptions > 0, 'bg-slate-100 text-slate-600' => $pulse->openExceptions === 0]) data-pulse="exceptions">{{ $pulse->openExceptions }}</span>
                        </a>
                    </li>
                    <li>
                        <a class="-mx-2 flex min-h-11 items-center justify-between gap-3 rounded-lg px-2 text-slate-700 hover:bg-slate-50" href="{{ route('cases.index') }}">
                            {{ __('dashboard.watch.claims') }}
                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold tabular-nums text-slate-600" data-pulse="claims">{{ $pulse->openClaims }}</span>
                        </a>
                    </li>
                    <li>
                        <a class="-mx-2 flex min-h-11 items-center justify-between gap-3 rounded-lg px-2 text-slate-700 hover:bg-slate-50" href="{{ route('cases.index') }}">
                            {{ __('dashboard.watch.time_bars') }}
                            <span @class(['rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums', 'bg-red-100 text-red-800' => $pulse->timeBarsAtRisk > 0, 'bg-slate-100 text-slate-600' => $pulse->timeBarsAtRisk === 0]) data-pulse="time-bars">{{ $pulse->timeBarsAtRisk }}</span>
                        </a>
                    </li>
                    <li>
                        <a class="-mx-2 flex min-h-11 items-center justify-between gap-3 rounded-lg px-2 text-slate-700 hover:bg-slate-50" href="{{ route('invoices.index') }}">
                            {{ __('dashboard.watch.invoices') }}
                            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs font-semibold tabular-nums text-slate-600" data-pulse="invoices">{{ $pulse->invoicesWaiting }}</span>
                        </a>
                    </li>
                </ul>

                @if ($pulse->showsMoney)
                    <dl class="mt-4 space-y-2 border-t border-slate-100 pt-4 text-sm">
                        <div class="flex items-baseline justify-between gap-3">
                            <dt class="text-slate-500">{{ __('dashboard.watch.claimed') }}</dt>
                            <dd class="font-semibold tabular-nums text-slate-900" data-pulse="claimed">{{ $pulse->claimed->format() }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-3">
                            <dt class="text-slate-500">{{ __('dashboard.watch.invoiced') }}</dt>
                            <dd class="font-semibold tabular-nums text-slate-900" data-pulse="invoiced">{{ $pulse->invoicedWaiting->format() }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-3 border-t border-slate-100 pt-2">
                            <dt class="text-slate-500">{{ __('dashboard.watch.result') }}</dt>
                            <dd @class(['font-semibold tabular-nums', 'text-red-700' => $pulse->result->amount->isNegative(), 'text-slate-900' => ! $pulse->result->amount->isNegative()]) data-pulse="result">{{ $pulse->result->format() }}</dd>
                        </div>
                    </dl>
                @endif

                @foreach ($pulse->gaps as $gap)
                    <p class="mt-3 text-xs text-slate-500">{{ __($gap, ['count' => 1]) }}</p>
                @endforeach
            </x-card>
        </div>
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card :title="__('dashboard.attention.title')" class="lg:col-span-2">
            <ul class="space-y-3">
                @unless ($user->hasConfirmedTwoFactor())
                    <li class="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 sm:flex-row sm:items-center sm:justify-between">
                        <span class="text-sm text-amber-900">{{ __('dashboard.attention.two_factor') }}</span>
                        <x-button variant="secondary" :href="route('account.profile').'#two-factor'">{{ __('dashboard.attention.two_factor_action') }}</x-button>
                    </li>
                @endunless
                @if ($operationsAttention === null)
                    <li class="rounded-lg border border-slate-200 p-3 text-sm text-slate-600">{{ __('dashboard.attention.none') }}</li>
                @elseif ($operationsAttention > 0)
                    <li class="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 sm:flex-row sm:items-center sm:justify-between">
                        <span class="text-sm font-medium text-amber-900">{{ trans_choice('operations.attention_banner', $operationsAttention, ['count' => $operationsAttention]) }}</span>
                        <x-button variant="secondary" :href="route('operations.index', ['attention' => 1])">{{ __('operations.show_attention') }}</x-button>
                    </li>
                @elseif ($openOperations === 0)
                    <li class="rounded-lg border border-slate-200 p-3 text-sm text-slate-600">{{ __('dashboard.attention.no_operations') }}</li>
                @else
                    <li class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ __('operations.attention_none') }}</li>
                @endif
            </ul>
        </x-card>

        <x-card :title="__('dashboard.company.title')">
            <p class="font-serif text-lg font-semibold text-slate-900">{{ $company->name }}</p>
            <dl class="mt-3 grid grid-cols-2 gap-3 text-sm lg:grid-cols-1">
                <div>
                    <dt class="text-slate-500">{{ __('dashboard.company.currency') }}</dt>
                    <dd class="font-medium text-slate-800">{{ $company->reporting_currency }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ __('dashboard.company.timezone') }}</dt>
                    <dd class="font-medium text-slate-800">{{ $company->default_timezone }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ __('dashboard.company.units') }}</dt>
                    <dd class="font-medium text-slate-800">{{ $company->mass_unit->label() }} · {{ $company->volume_unit->label() }}</dd>
                </div>
            </dl>
            @can(App\Domain\Identity\Enums\Permission::CompanySettingsManage->value)
                <x-button variant="secondary" class="mt-4 w-full" :href="route('settings.company.edit')">{{ __('ui.nav.company') }}</x-button>
            @endcan
        </x-card>
    </div>
</x-layouts.app>
