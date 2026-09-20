@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
@php
    // A change against the window before this one, or an honest word when there is nothing to compare.
    $change = function ($value): string {
        if ($value === null) {
            return '<span class="stat-note">'.e(__('dashboard.pulse.no_comparison')).'</span>';
        }
        $tone = $value->isPositive() ? 'text-emerald-700' : ($value->isNegative() ? 'text-red-700' : 'text-slate-500');

        return '<span class="stat-note"><span class="font-medium '.$tone.'">'
            .($value->isPositive() ? '+' : '').e((string) $value).' %</span> '.e(__('dashboard.pulse.vs_previous')).'</span>';
    };
@endphp
<x-layouts.app :title="__('dashboard.title')">
    <x-page-header :eyebrow="$company->name" :title="__('dashboard.greeting', ['name' => $user->name])">
        @if ($pulse)
            <p class="mt-2 text-sm text-slate-500">{{ __('dashboard.period_range', ['from' => $pulse->from->isoFormat('D MMM YYYY'), 'to' => $pulse->to->isoFormat('D MMM YYYY')]) }}</p>

            {{-- One segmented control rather than four buttons: the window is a choice, not an action. --}}
            <x-slot:actions>
                <div class="inline-flex rounded-lg border border-slate-200 bg-white p-1" data-period="{{ $period->value }}">
                    @foreach ($periods as $value => $label)
                        <a href="{{ route('dashboard', ['period' => $value]) }}" @class([
                            'inline-flex min-h-9 items-center rounded-md px-3 text-sm font-medium transition-colors',
                            'bg-slate-900 text-white' => $value === $period->value,
                            'text-slate-600 hover:text-slate-900' => $value !== $period->value,
                        ]) @if ($value === $period->value) aria-current="page" @endif>{{ $label }}</a>
                    @endforeach
                </div>
            </x-slot:actions>
        @endif
    </x-page-header>

    {{-- What needs somebody, said plainly and only when there is something to say. --}}
    @unless ($user->hasConfirmedTwoFactor())
        <div class="flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm text-amber-900">{{ __('dashboard.attention.two_factor') }}</p>
            <x-button variant="secondary" :href="route('account.profile').'#two-factor'">{{ __('dashboard.attention.two_factor_action') }}</x-button>
        </div>
    @endunless

    @if (($operationsAttention ?? 0) > 0)
        <div class="flex flex-col gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm font-medium text-amber-900">{{ trans_choice('operations.attention_banner', $operationsAttention, ['count' => $operationsAttention]) }}</p>
            <x-button variant="secondary" :href="route('operations.index', ['attention' => 1])">{{ __('operations.show_attention') }}</x-button>
        </div>
    @elseif ($operationsAttention !== null && ($openOperations ?? 0) > 0)
        <p class="text-sm text-slate-500">{{ __('operations.attention_none') }}</p>
    @endif

    @if ($pulse)
        {{-- What the company did in the window, and what it is carrying now — one band, not four boxes. --}}
        <dl class="stat-band">
            <x-stat :label="__('dashboard.pulse.completed')" :value="$pulse->completed" data-pulse="completed">
                {!! $change($pulse->completedChange()) !!}
            </x-stat>

            <x-stat :label="__('dashboard.pulse.active')" :value="$pulse->active"
                    :note="__('dashboard.pulse.upcoming', ['count' => $pulse->upcoming])"
                    :href="route('operations.index')" data-pulse="active" />

            <x-stat :label="__('dashboard.pulse.delivered')" :value="$quantities->format($pulse->delivered, scale: 0)" data-pulse="delivered">
                {!! $change($pulse->deliveredChange()) !!}
            </x-stat>

            <x-stat :label="__('dashboard.pulse.trips')" :value="number_format($pulse->trips)" data-pulse="trips">
                {!! $change($pulse->tripsChange()) !!}
            </x-stat>
        </dl>

        <div class="grid items-start gap-5 lg:grid-cols-3">
            {{-- Twelve months of delivered cargo: the shape of the year, not just this window. --}}
            <x-card :title="__('dashboard.chart.title')" :description="__('dashboard.chart.help')" class="lg:col-span-2">
                @if ($pulse->hasSeries())
                    <div class="flex h-40 items-end gap-2" role="img" aria-label="{{ __('dashboard.chart.title') }}">
                        @foreach ($chart as $bar)
                            <div class="flex h-full flex-1 flex-col items-center justify-end gap-1.5" data-chart-month="{{ $bar['label'] }}" title="{{ $bar['label'] }} · {{ $bar['delivered'] }} · {{ __('dashboard.chart.completed', ['count' => $bar['completed']]) }}">
                                @if ($bar['completed'] > 0)
                                    <span class="text-[10px] font-semibold text-brass-700">{{ $bar['completed'] }}</span>
                                @endif
                                <div class="w-full rounded-t-sm bg-brand-600/85" style="height: {{ $bar['height'] }}%"></div>
                                <span class="text-[10px] text-slate-400">{{ $bar['label'] }}</span>
                            </div>
                        @endforeach
                    </div>
                    <p class="mt-4 text-xs text-slate-500">{{ __('dashboard.chart.legend') }}</p>
                @else
                    <p class="text-sm text-slate-500">{{ __('dashboard.chart.empty') }}</p>
                @endif
            </x-card>

            <x-card :title="__('dashboard.watch.title')">
                <ul class="-mx-2 text-sm">
                    @foreach ([
                        ['exceptions', __('dashboard.watch.exceptions'), route('anomalies.index'), $pulse->openExceptions, $pulse->openExceptions > 0 ? 'bg-amber-100 text-amber-900' : null],
                        ['claims', __('dashboard.watch.claims'), route('cases.index'), $pulse->openClaims, null],
                        ['time-bars', __('dashboard.watch.time_bars'), route('cases.index'), $pulse->timeBarsAtRisk, $pulse->timeBarsAtRisk > 0 ? 'bg-red-100 text-red-800' : null],
                        ['invoices', __('dashboard.watch.invoices'), route('invoices.index'), $pulse->invoicesWaiting, null],
                    ] as [$key, $label, $url, $count, $tone])
                        <li>
                            <a class="flex min-h-11 items-center justify-between gap-3 rounded-lg px-2 text-slate-700 transition-colors hover:bg-slate-50 hover:text-slate-900" href="{{ $url }}">
                                {{ $label }}
                                <span class="rounded-full px-2 py-0.5 text-xs font-semibold tabular-nums {{ $tone ?? 'bg-slate-100 text-slate-600' }}" data-pulse="{{ $key }}">{{ $count }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                @if ($pulse->showsMoney)
                    <dl class="mt-4 space-y-2.5 border-t border-slate-100 pt-4 text-sm">
                        <div class="flex items-baseline justify-between gap-3">
                            <dt class="text-slate-500">{{ __('dashboard.watch.claimed') }}</dt>
                            <dd class="font-semibold tabular-nums text-slate-900" data-pulse="claimed">{{ $pulse->claimed->format() }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-3">
                            <dt class="text-slate-500">{{ __('dashboard.watch.invoiced') }}</dt>
                            <dd class="font-semibold tabular-nums text-slate-900" data-pulse="invoiced">{{ $pulse->invoicedWaiting->format() }}</dd>
                        </div>
                        <div class="flex items-baseline justify-between gap-3 border-t border-slate-100 pt-2.5">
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
    @elseif ($operationsAttention === null)
        <x-card><p class="text-sm text-slate-500">{{ __('dashboard.attention.none') }}</p></x-card>
    @endif

    {{-- Where this workspace is set, for the rare moment somebody needs to check. --}}
    <x-card :title="__('dashboard.company.title')">
        <dl class="grid gap-x-6 gap-y-4 sm:grid-cols-2 lg:grid-cols-4">
            <div><dt class="field-label">{{ __('dashboard.company.title') }}</dt><dd class="mt-1 font-medium text-slate-800">{{ $company->name }}</dd></div>
            <div><dt class="field-label">{{ __('dashboard.company.currency') }}</dt><dd class="mt-1 font-medium text-slate-800">{{ $company->reporting_currency }}</dd></div>
            <div><dt class="field-label">{{ __('dashboard.company.timezone') }}</dt><dd class="mt-1 font-medium text-slate-800">{{ $company->default_timezone }}</dd></div>
            <div><dt class="field-label">{{ __('dashboard.company.units') }}</dt><dd class="mt-1 font-medium text-slate-800">{{ $company->mass_unit->label() }} · {{ $company->volume_unit->label() }}</dd></div>
        </dl>
        @can(App\Domain\Identity\Enums\Permission::CompanySettingsManage->value)
            <x-button variant="secondary" class="mt-5" :href="route('settings.company.edit')">{{ __('ui.nav.company') }}</x-button>
        @endcan
    </x-card>
</x-layouts.app>
