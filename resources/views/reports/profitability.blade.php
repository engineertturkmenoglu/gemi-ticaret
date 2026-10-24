@php
    use App\Support\Numbers\LocaleDecimalFormatter;
    use Brick\Math\BigDecimal;

    $locale = app()->getLocale();
    $num = fn (BigDecimal $value, int $scale = 0): string => LocaleDecimalFormatter::number($value, $scale, $locale);
    $pct = fn (?BigDecimal $value): string => $value === null ? '—' : $num($value, 1).' %';
    $marginTone = fn (?BigDecimal $value): string => match (true) {
        $value === null => 'bg-slate-100 text-slate-600 ring-slate-200',
        $value->isNegative() => 'bg-red-50 text-red-700 ring-red-200',
        $value->isLessThan(2) => 'bg-amber-50 text-amber-700 ring-amber-200',
        default => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    };
    $total = $report['total'];
    $perTonne = $report['perTonne'];
    $voyages = $report['voyages'];
    $ranked = collect($voyages)->filter(fn ($v) => $v['margin'] !== null)->sort(fn ($a, $b) => $b['margin']->compareTo($a['margin']))->values();
    $blockTone = ['cargo' => 'bg-slate-500', 'freight' => 'bg-brand-500', 'port' => 'bg-sky-500', 'inland' => 'bg-violet-500', 'laytime' => 'bg-amber-500', 'other' => 'bg-rose-400'];
@endphp
<x-layouts.app :title="__('reports.profit.title')">
    @include('reports.partials.toolbar', [
        'title' => __('reports.profit.title'), 'lede' => __('reports.profit.lede'),
        'route' => 'reports.profitability', 'exportRoute' => 'reports.profitability.export', 'withCommodity' => true,
    ])

    <dl @class(['stat-band', 'lg:grid-cols-5' => $canSeeMoney]) data-report-totals>
        <x-stat :label="__('reports.profit.voyages')" :value="$total['count']" icon="check" accent="emerald" data-figure="count" />
        <x-stat :label="__('reports.profit.tonnes')" :value="$num($total['tonnes']).' t'" icon="scale" accent="cyan" data-figure="tonnes" />
        @if ($canSeeMoney)
            <x-stat :label="__('reports.profit.revenue')" :value="$total['revenue']?->format() ?? '—'" icon="banknotes" accent="brand" data-figure="revenue" />
            <x-stat :label="__('reports.profit.result')" :value="$total['result']?->format() ?? '—'" icon="chart" accent="violet"
                    :tone="$total['result']?->isNegative() ? 'critical' : ($total['result']?->amount->isPositive() ? 'positive' : null)" data-figure="result" />
            <x-stat :label="__('reports.profit.margin')" :value="$pct($total['margin'])" icon="scales" accent="amber" data-figure="margin" />
        @endif
    </dl>

    @if ($report['capped'])
        <p class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('reports.capped', ['count' => App\Domain\Reporting\Services\ProfitabilityReport::LIMIT]) }}</p>
    @endif

    @if ($voyages === [])
        <x-card><p class="text-sm text-slate-500">{{ __('reports.profit.empty') }}</p></x-card>
    @else
        @if ($canSeeMoney && $perTonne)
            <div class="grid items-start gap-5 xl:grid-cols-3 [&>*]:min-w-0">
                {{-- The sale price of a tonne, and what each block of cost takes out of it. --}}
                <x-card :title="__('reports.profit.per_tonne_title')" :description="__('reports.profit.per_tonne_help')" class="xl:col-span-2" data-per-tonne>
                    @php
                        $price = $perTonne['price']->amount;
                        $width = fn (BigDecimal $amount): string => $price->isPositive() ? (string) BigDecimal::min(BigDecimal::of(100), $amount->abs()->multipliedBy(100)->dividedBy($price, 1, Brick\Math\RoundingMode::HalfUp)) : '0';
                    @endphp
                    <ul class="space-y-3 text-sm">
                        <li class="grid grid-cols-[1fr_auto] gap-y-1.5 sm:grid-cols-[minmax(0,11rem)_1fr_6.5rem] items-center gap-3">
                            <span class="font-semibold text-slate-900">{{ __('reports.profit.price') }}</span>
                            <span class="order-last col-span-2 h-3 rounded-full bg-gradient-to-r from-emerald-500 to-emerald-400 sm:order-none sm:col-span-1" style="width: 100%"></span>
                            <span class="text-right font-semibold tabular-nums text-slate-900">{{ $perTonne['price']->format() }}</span>
                        </li>
                        @foreach ($perTonne['blocks'] as $block => $amount)
                            <li class="grid grid-cols-[1fr_auto] gap-y-1.5 sm:grid-cols-[minmax(0,11rem)_1fr_6.5rem] items-center gap-3" data-block="{{ $block }}">
                                <span class="truncate text-slate-600">{{ __('reports.profit.blocks.'.$block) }}</span>
                                <span class="order-last col-span-2 h-3 overflow-hidden rounded-full bg-slate-100 sm:order-none sm:col-span-1">
                                    <span class="block h-full rounded-full {{ $amount->isNegative() ? 'bg-emerald-400' : $blockTone[$block] }}" style="width: {{ $width($amount->amount) }}%"></span>
                                </span>
                                <span @class(['text-right tabular-nums', 'text-emerald-700' => $amount->isNegative(), 'text-slate-700' => ! $amount->isNegative()])>{{ $amount->isNegative() ? '+'.$amount->negated()->format() : '−'.$amount->format() }}</span>
                            </li>
                        @endforeach
                        <li class="grid grid-cols-[1fr_auto] gap-y-1.5 sm:grid-cols-[minmax(0,11rem)_1fr_6.5rem] items-center gap-3 border-t border-slate-100 pt-3">
                            <span class="font-semibold text-slate-900">{{ __('reports.profit.result_per_tonne') }}</span>
                            <span class="order-last col-span-2 h-3 overflow-hidden rounded-full bg-slate-100 sm:order-none sm:col-span-1">
                                <span class="block h-full rounded-full {{ $perTonne['result']->isNegative() ? 'bg-red-500' : 'bg-brand-600' }}" style="width: {{ $width($perTonne['result']->amount) }}%"></span>
                            </span>
                            <span @class(['text-right font-semibold tabular-nums', 'text-red-600' => $perTonne['result']->isNegative(), 'text-brand-700' => ! $perTonne['result']->isNegative()])>{{ $perTonne['result']->format() }}</span>
                        </li>
                    </ul>
                    <p class="mt-3 text-xs text-slate-500">{{ __('reports.profit.per_tonne_basis', ['tonnes' => $num($perTonne['tonnes'])]) }}</p>
                </x-card>

                {{-- The voyages at either end of the margin range. --}}
                <x-card :title="__('reports.profit.best').' / '.__('reports.profit.worst')">
                    @foreach ([[__('reports.profit.best'), $ranked->take(3)], [__('reports.profit.worst'), $ranked->reverse()->take(3)]] as [$heading, $set])
                        <p class="field-label {{ $loop->first ? '' : 'mt-4 border-t border-slate-100 pt-4' }}">{{ $heading }}</p>
                        <ul class="mt-2 space-y-2">
                            @foreach ($set as $voyage)
                                <li class="flex items-center justify-between gap-3 text-sm">
                                    <a href="{{ route('operations.show', $voyage['operation']) }}" class="min-w-0 truncate font-medium text-slate-800 hover:text-brand-700">{{ $voyage['operation']->reference }} · {{ $voyage['operation']->vessel?->name }}</a>
                                    <span class="shrink-0 rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $marginTone($voyage['margin']) }}">{{ $pct($voyage['margin']) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    @endforeach
                </x-card>
            </div>

            {{-- A gain rises from the middle line, a loss falls below it. --}}
            @php
                $peak = collect($report['byMonth'])->map(fn ($m) => $m['result']?->amount->abs() ?? BigDecimal::zero())->reduce(fn ($carry, $v) => BigDecimal::max($carry, $v), BigDecimal::zero());
            @endphp
            <x-card :title="__('reports.profit.by_month')" :description="__('reports.profit.by_month_help')" data-month-chart>
                <div class="relative flex h-44 gap-1.5 sm:gap-2.5" role="img" aria-label="{{ __('reports.profit.by_month') }}">
                    <div class="pointer-events-none absolute inset-x-0 top-1/2 border-t border-slate-300" aria-hidden="true"></div>
                    @foreach ($report['byMonth'] as $month)
                        @php
                            $amount = $month['result']?->amount ?? BigDecimal::zero();
                            $height = $peak->isPositive() && ! $amount->isZero() ? max(4, (int) (string) $amount->abs()->multipliedBy(100)->dividedBy($peak, 0, Brick\Math\RoundingMode::HalfUp)) : 0;
                        @endphp
                        <div class="flex h-full flex-1 flex-col items-center" title="{{ $month['label'] }} · {{ $month['result']?->format() }} · {{ trans_choice('reports.profit.operations', $month['count'], ['count' => $month['count']]) }}">
                            <div class="flex h-1/2 w-full items-end justify-center">
                                @if ($amount->isPositive())<div class="w-full max-w-9 rounded-t-md bg-gradient-to-t from-emerald-600 to-emerald-400" style="height: {{ $height }}%"></div>@endif
                            </div>
                            <div class="flex h-1/2 w-full items-start justify-center">
                                @if ($amount->isNegative())<div class="w-full max-w-9 rounded-b-md bg-gradient-to-b from-red-600 to-red-400" style="height: {{ $height }}%"></div>@endif
                            </div>
                        </div>
                    @endforeach
                </div>
                <div class="mt-2 flex gap-1.5 sm:gap-2.5" aria-hidden="true">
                    @foreach ($report['byMonth'] as $month)
                        <span class="flex-1 truncate text-center text-[10px] font-medium text-slate-400">{{ $month['label'] }}</span>
                    @endforeach
                </div>
            </x-card>
        @endif

        {{-- The same total read three ways. --}}
        <div class="grid items-start gap-5 lg:grid-cols-2 2xl:grid-cols-3 [&>*]:min-w-0">
            @foreach (['byCommodity' => 'by_commodity', 'byBuyer' => 'by_buyer', 'byRoute' => 'by_route'] as $key => $title)
                <x-card :title="__('reports.profit.'.$title)" data-group="{{ $key }}">
                    <div class="-mx-2 overflow-x-auto">
                        <table class="w-full min-w-[20rem] text-left text-sm">
                            <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">
                                <tr>
                                    <th class="px-2 py-2.5"></th>
                                    <th class="px-2 py-2.5 text-right">{{ __('reports.columns.tonnes') }}</th>
                                    @if ($canSeeMoney)
                                        <th class="px-2 py-2.5 text-right">{{ __('reports.columns.result') }}</th>
                                        <th class="px-2 py-2.5 text-right">{{ __('reports.columns.margin') }}</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100">
                                @foreach ($report[$key] as $row)
                                    <tr>
                                        <td class="px-2 py-2.5"><span class="font-medium text-slate-800">{{ $row['label'] }}</span><span class="block text-xs text-slate-500">{{ trans_choice('reports.profit.operations', $row['count'], ['count' => $row['count']]) }}</span></td>
                                        <td class="px-2 py-2.5 text-right tabular-nums text-slate-700">{{ $num($row['tonnes']) }}</td>
                                        @if ($canSeeMoney)
                                            <td @class(['px-2 py-2.5 text-right font-semibold tabular-nums', 'text-red-600' => $row['result']?->isNegative(), 'text-slate-900' => ! $row['result']?->isNegative()])>{{ $row['result']?->format() }}</td>
                                            <td class="px-2 py-2.5 text-right"><span class="rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $marginTone($row['margin']) }}">{{ $pct($row['margin']) }}</span></td>
                                        @endif
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </x-card>
            @endforeach
        </div>

        {{-- Every voyage behind the figures above. --}}
        <section class="surface overflow-hidden" data-voyages>
            <header class="border-b border-slate-100 px-5 py-4 sm:px-6">
                <h2 class="flex items-center gap-2.5 text-base font-semibold text-slate-900 sm:text-[17px]"><span class="h-4 w-1 rounded-full bg-gradient-to-b from-brand-500 to-brass-500" aria-hidden="true"></span>{{ __('reports.profit.voyages_title') }}</h2>
            </header>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[48rem] text-left text-sm">
                    <thead class="border-b border-slate-200 bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-2.5">{{ __('reports.columns.operation') }}</th>
                            <th class="px-3 py-2.5">{{ __('reports.columns.buyer') }}</th>
                            <th class="px-3 py-2.5">{{ __('reports.columns.route') }}</th>
                            <th class="px-3 py-2.5">{{ __('reports.columns.finished') }}</th>
                            <th class="px-3 py-2.5 text-right">{{ __('reports.columns.tonnes') }}</th>
                            @if ($canSeeMoney)
                                <th class="px-3 py-2.5 text-right">{{ __('reports.columns.revenue') }}</th>
                                <th class="px-3 py-2.5 text-right">{{ __('reports.columns.result') }}</th>
                                <th class="px-5 py-2.5 text-right">{{ __('reports.columns.margin') }}</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($voyages as $voyage)
                            @php
                                $operation = $voyage['operation'];
                            @endphp
                            <tr data-voyage="{{ $operation->reference }}">
                                <td class="px-5 py-2.5"><a href="{{ route('operations.pnl', $operation) }}" class="font-semibold text-brand-700 hover:underline">{{ $operation->reference }}</a><span class="block text-xs text-slate-500">{{ $operation->vessel?->name }} · {{ $operation->commodity->name }}</span></td>
                                <td class="px-3 py-2.5 text-slate-700">{{ $operation->buyer?->name ?? '—' }}</td>
                                <td class="px-3 py-2.5 whitespace-nowrap text-slate-700">{{ $operation->loadPort?->unlocode }} → {{ $operation->dischargePort?->unlocode }}</td>
                                <td class="px-3 py-2.5 whitespace-nowrap text-slate-700">{{ $voyage['finishedAt']->isoFormat('D MMM YYYY') }}</td>
                                <td class="px-3 py-2.5 text-right tabular-nums text-slate-700">{{ $voyage['tonnes'] !== null ? $num($voyage['tonnes']) : '—' }}</td>
                                @if ($canSeeMoney)
                                    <td class="px-3 py-2.5 text-right tabular-nums text-slate-700">{{ $voyage['revenue']?->format() }}</td>
                                    <td @class(['px-3 py-2.5 text-right font-semibold tabular-nums', 'text-red-600' => $voyage['result']?->isNegative(), 'text-emerald-700' => ! $voyage['result']?->isNegative()])>{{ $voyage['result']?->format() }}</td>
                                    <td class="px-5 py-2.5 text-right"><span class="rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $marginTone($voyage['margin']) }}">{{ $pct($voyage['margin']) }}</span></td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </section>

        @if ($canSeeMoney && $report['unconverted'] !== [])
            <x-card :title="__('reports.unconverted_title')" :description="__('reports.unconverted_help')" data-unconverted>
                <ul class="divide-y divide-slate-100 text-sm">
                    @foreach ($report['unconverted'] as $line)
                        <li class="flex items-center justify-between gap-3 py-2"><span class="min-w-0 truncate text-slate-700">{{ $line['operation'] }} · {{ $line['label'] }}</span><span class="shrink-0 tabular-nums text-slate-900">{{ $line['amount']->format() }}</span></li>
                    @endforeach
                </ul>
            </x-card>
        @endif
    @endif
</x-layouts.app>
