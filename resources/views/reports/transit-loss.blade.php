@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
@php
    use App\Domain\Measurement\Enums\UnitOfMeasure;
    use App\Support\Numbers\LocaleDecimalFormatter;
    use Brick\Math\BigDecimal;

    $locale = app()->getLocale();
    $pct = fn (?BigDecimal $value): string => $value === null ? '—' : LocaleDecimalFormatter::number($value, 3, $locale).' %';
    $total = $report['total'];
    // Bars scale to the largest monthly rate either side of zero, so a gain and a loss of the same size match.
    $peak = collect($report['months'])->map(fn ($m) => $m['pct']?->abs() ?? BigDecimal::zero())->reduce(fn ($c, $v) => BigDecimal::max($c, $v), BigDecimal::zero());
    $height = fn (?BigDecimal $value): int => $value === null || ! $peak->isPositive() || $value->isZero() ? 0
        : max(4, (int) (string) $value->abs()->multipliedBy(100)->dividedBy($peak, 0, Brick\Math\RoundingMode::HalfUp));
    // Rows' loss bars scale to the worst shortage among them.
    $worst = fn (array $rows): BigDecimal => collect($rows)->map(fn ($r) => $r['pct'] !== null && $r['pct']->isNegative() ? $r['pct']->abs() : BigDecimal::zero())->reduce(fn ($c, $v) => BigDecimal::max($c, $v), BigDecimal::zero());
@endphp
<x-layouts.app :title="__('reports.loss.title')">
    @include('reports.partials.toolbar', [
        'title' => __('reports.loss.title'), 'lede' => __('reports.loss.lede'),
        'route' => 'reports.transit-loss', 'exportRoute' => 'reports.transit-loss.export', 'withCommodity' => true, 'withCarrier' => true,
    ])

    <dl class="stat-band lg:grid-cols-5" data-report-totals>
        <x-stat :label="__('reports.loss.trips')" :value="LocaleDecimalFormatter::number(BigDecimal::of($total['trips']), 0, $locale)" icon="truck" accent="violet" data-figure="trips" />
        <x-stat :label="__('reports.loss.loaded')" :value="$quantities->format($total['port'], scale: 0)" icon="scale" accent="cyan" data-figure="loaded" />
        <x-stat :label="__('reports.loss.loss')" :value="$quantities->format($total['loss'], UnitOfMeasure::Kilogram, 0)" icon="alert" accent="amber" :tone="$total['loss']->base->isNegative() ? 'warning' : null" data-figure="loss" />
        <x-stat :label="__('reports.loss.loss_pct')" :value="$pct($total['pct'])" icon="chart" accent="rose" :tone="$total['pct']?->isNegative() ? 'warning' : null" data-figure="pct" />
        <x-stat :label="__('reports.loss.beyond')" :value="$total['beyond']" icon="alert" accent="brand" :tone="$total['beyond'] > 0 ? 'critical' : null" data-figure="beyond" />
    </dl>

    @if ($total['trips'] === 0)
        <x-card><p class="text-sm text-slate-500">{{ __('reports.loss.empty') }}</p></x-card>
    @else
        <x-card :title="__('reports.loss.chart_title')" :description="__('reports.loss.chart_help')" data-loss-chart>
            <div class="relative flex h-48 gap-1.5 sm:gap-2.5" role="img" aria-label="{{ __('reports.loss.chart_title') }}">
                <div class="pointer-events-none absolute inset-x-0 top-1/4 border-t border-slate-300" aria-hidden="true"></div>
                @foreach ($report['months'] as $month)
                    <div class="group flex h-full flex-1 flex-col items-center" title="{{ $month['label'] }} · {{ $pct($month['pct']) }} · {{ $month['trips'] }}">
                        {{-- Gains are rare and small: a quarter of the height above the line, the rest for shortages. --}}
                        <div class="flex h-1/4 w-full items-end justify-center">
                            @if ($month['pct']?->isPositive())<div class="w-full max-w-9 rounded-t-md bg-emerald-400" style="height: {{ $height($month['pct']) }}%"></div>@endif
                        </div>
                        <div class="flex h-3/4 w-full flex-col items-center justify-start">
                            @if ($month['pct']?->isNegative())
                                <div class="w-full max-w-9 rounded-b-md bg-gradient-to-b from-amber-500 to-red-500 transition-opacity group-hover:opacity-80" style="height: {{ $height($month['pct']) }}%"></div>
                                <span class="mt-1 text-[10px] font-semibold tabular-nums text-slate-500">{{ LocaleDecimalFormatter::number($month['pct'], 2, $locale) }}</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
            <div class="mt-2 flex gap-1.5 sm:gap-2.5" aria-hidden="true">
                @foreach ($report['months'] as $month)
                    <span class="flex-1 truncate text-center text-[10px] font-medium text-slate-400">{{ $month['label'] }}</span>
                @endforeach
            </div>
        </x-card>

        <div class="grid items-start gap-5 lg:grid-cols-2 2xl:grid-cols-3 [&>*]:min-w-0">
            @foreach (['carriers' => 'by_carrier', 'routes' => 'by_route', 'commodities' => 'by_commodity'] as $key => $title)
                @php
                    $scale = $worst($report[$key]);
                @endphp
                <x-card :title="__('reports.loss.'.$title)" data-group="{{ $key }}">
                    <ul class="space-y-3 text-sm">
                        @foreach ($report[$key] as $row)
                            <li data-row="{{ $row['key'] }}">
                                <div class="flex items-baseline justify-between gap-3">
                                    <span class="min-w-0 truncate font-medium text-slate-800">{{ $row['label'] }}</span>
                                    <span @class(['shrink-0 font-semibold tabular-nums', 'text-amber-700' => $row['pct']?->isNegative(), 'text-slate-700' => ! $row['pct']?->isNegative()])>{{ $pct($row['pct']) }}</span>
                                </div>
                                <div class="mt-1 h-2 overflow-hidden rounded-full bg-slate-100">
                                    <div class="h-full rounded-full bg-gradient-to-r from-amber-400 to-red-500" style="width: {{ $scale->isPositive() && $row['pct']?->isNegative() ? max(3, (int) (string) $row['pct']->abs()->multipliedBy(100)->dividedBy($scale, 0, Brick\Math\RoundingMode::HalfUp)) : 0 }}%"></div>
                                </div>
                                <p class="mt-1 text-xs text-slate-500">{{ $row['trips'] }} · {{ $quantities->format($row['port'], scale: 0) }} · {{ $quantities->format($row['loss'], UnitOfMeasure::Kilogram, 0) }}@if ($row['beyond'] > 0) · <span class="font-medium text-red-600">{{ __('reports.loss.beyond') }} {{ $row['beyond'] }}</span>@endif</p>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endforeach
        </div>
    @endif
</x-layouts.app>
