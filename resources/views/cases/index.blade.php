@php
    use App\Domain\Cases\Enums\CaseStatus;
    use App\Domain\Cases\Enums\CaseType;
    $statusClass = fn (CaseStatus $s) => match ($s) {
        CaseStatus::Recovered => 'bg-emerald-50 text-emerald-800',
        CaseStatus::WrittenOff => 'bg-slate-200 text-slate-700',
        CaseStatus::Submitted, CaseStatus::Negotiating => 'bg-sky-50 text-sky-900',
        default => 'bg-amber-50 text-amber-900',
    };
@endphp
<x-layouts.app :title="__('cases.title')">
    <p class="text-sm text-slate-600">{{ __('cases.subtitle') }}</p>

    @if ($kpis !== [])
        <div class="space-y-3" data-kpis>
            @foreach ($kpis as $kpi)
                <dl class="grid grid-cols-2 gap-3 lg:grid-cols-6" data-kpi-direction="{{ $kpi['direction']->value }}">
                    <div class="rounded-xl border border-slate-200 bg-white p-3"><dt class="text-xs text-slate-500">{{ __('cases.kpi.cases', ['currency' => $kpi['currency']]) }} · {{ $kpi['direction']->label() }}</dt><dd class="mt-1 text-xl font-semibold">{{ $kpi['cases'] }}</dd><dd class="text-xs text-slate-500">{{ __('cases.kpi.open', ['count' => $kpi['open']]) }}</dd></div>
                    <div class="rounded-xl border border-slate-200 bg-white p-3"><dt class="text-xs text-slate-500">{{ __('cases.kpi.detected') }}</dt><dd class="mt-1 text-xl font-semibold" data-kpi-detected>{{ $kpi['detected']->format() }}</dd></div>
                    <div class="rounded-xl border border-slate-200 bg-white p-3"><dt class="text-xs text-slate-500">{{ __('cases.kpi.claimed') }}</dt><dd class="mt-1 text-xl font-semibold">{{ $kpi['claimed']->format() }}</dd></div>
                    <div class="rounded-xl border border-slate-200 bg-white p-3"><dt class="text-xs text-slate-500">{{ __('cases.kpi.agreed') }}</dt><dd class="mt-1 text-xl font-semibold">{{ $kpi['agreed']->format() }}</dd></div>
                    <div class="rounded-xl border border-emerald-200 bg-white p-3"><dt class="text-xs text-slate-500">{{ $kpi['direction']->value === 'payable' ? __('cases.kpi.paid') : __('cases.kpi.recovered') }}</dt><dd class="mt-1 text-xl font-semibold text-emerald-700" data-kpi-recovered>{{ $kpi['recovered']->format() }}</dd>@if ($kpi['recovery_rate'] !== null)<dd class="text-xs text-slate-500">{{ __('cases.kpi.rate', ['rate' => App\Support\Numbers\LocaleDecimalFormatter::number($kpi['recovery_rate'], 1, app()->getLocale())]) }}</dd>@endif</div>
                    <div class="rounded-xl border border-slate-200 bg-white p-3"><dt class="text-xs text-slate-500">{{ __('cases.kpi.written_off') }}</dt><dd class="mt-1 text-xl font-semibold">{{ $kpi['written_off']->format() }}</dd></div>
                </dl>
            @endforeach
        </div>
    @endif

    @if ($timeBars->isNotEmpty())
        <x-card :title="__('cases.time_bars_title')" :description="__('cases.time_bars_help')">
            <ul class="divide-y divide-slate-100 text-sm" data-time-bars>
                @foreach ($timeBars as $tb)
                    @php
                        $days = (int) Carbon\CarbonImmutable::parse($today->toDateString(), 'UTC')->diffInDays($tb->time_bar_on, false);
                    @endphp
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-time-bar-days="{{ $days }}">
                        <a class="font-medium text-brand-700 hover:underline" href="{{ route('cases.show', $tb) }}">{{ $tb->reference }} · {{ $tb->title }}</a>
                        <span @class(['rounded-full px-2 py-0.5 text-xs font-semibold', 'bg-red-600 text-white' => $days <= 7, 'bg-amber-100 text-amber-900' => $days > 7 && $days <= 30, 'bg-slate-100 text-slate-700' => $days > 30])>
                            {{ $tb->time_bar_on?->format('d.m.Y') }} · {{ $days < 0 ? __('cases.time_bar_passed', ['days' => abs($days)]) : __('cases.days_left', ['days' => $days]) }} · {{ $tb->direction->label() }}
                        </span>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    <form method="GET" action="{{ route('cases.index') }}" class="surface grid gap-3 p-4 sm:p-5 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
        <x-select name="status" :label="__('cases.fields.status')" :options="['active' => __('cases.filter_active'), 'closed' => __('cases.filter_closed')] + collect(CaseStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :selected="$filters['status'] ?? null" :placeholder="__('anomalies.all')" />
        <x-select name="type" :label="__('cases.fields.type')" :options="CaseType::options()" :selected="$filters['type'] ?? null" :placeholder="__('anomalies.all')" />
        <x-button variant="secondary">{{ __('ui.filter') }}</x-button>
    </form>

    @if ($cases->isEmpty())
        <x-card><p class="text-sm text-slate-500">{{ __('cases.none') }}</p></x-card>
    @else
        <ul class="divide-y divide-slate-200 overflow-hidden surface">
            @foreach ($cases as $case)
                <li data-case="{{ $case->reference }}">
                    <a href="{{ route('cases.show', $case) }}" class="block px-4 py-4 transition-colors hover:bg-slate-50 sm:px-5">
                        <span class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold text-slate-900">{{ $case->reference }} · {{ $case->title }}</span>
                            <span class="flex gap-1"><span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs">{{ $case->direction->label() }}</span><span class="rounded-full px-2 py-0.5 text-xs {{ $statusClass($case->status) }}">{{ $case->status->label() }}</span></span>
                        </span>
                        <span class="mt-1 block text-xs text-slate-500">{{ $case->type->label() }} · {{ $case->operation->reference }}@if ($case->counterparty) · {{ $case->counterparty->name }}@endif @if ($case->owner) · {{ $case->owner->name }}@endif</span>
                        <span class="mt-1 block text-sm text-slate-700">{{ __('cases.amounts_line', ['detected' => $case->detected()?->format() ?? '—', 'claimed' => $case->claimed()?->format() ?? '—', 'recovered' => $case->recovered()->format()]) }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        {{ $cases->links() }}
    @endif
</x-layouts.app>
