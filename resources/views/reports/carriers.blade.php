@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
@php
    use App\Support\Numbers\LocaleDecimalFormatter;
    use Brick\Math\BigDecimal;

    $locale = app()->getLocale();
    $num = fn (BigDecimal $value, int $scale = 0): string => LocaleDecimalFormatter::number($value, $scale, $locale);
    $pct = fn (?BigDecimal $value, int $scale = 2): string => $value === null ? '—' : $num($value, $scale).' %';
    $carriers = $report['carriers'];
    $trips = array_sum(array_column($carriers, 'trips'));
    $beyond = array_sum(array_column($carriers, 'beyond'));
    $port = array_reduce($carriers, fn ($c, $r) => $c->plus($r['deliveredPort']->base), BigDecimal::zero());
    $loss = array_reduce($carriers, fn ($c, $r) => $c->plus($r['loss']->base), BigDecimal::zero());
    $avgLoss = $port->isPositive() ? $loss->multipliedBy(100)->dividedBy($port, 3, Brick\Math\RoundingMode::HalfUp) : null;
    $gradeTone = ['A' => 'from-emerald-500 to-emerald-700', 'B' => 'from-brand-500 to-brand-700', 'C' => 'from-amber-500 to-orange-600', 'D' => 'from-red-500 to-red-700'];
    $barTone = ['A' => 'bg-emerald-500', 'B' => 'bg-brand-500', 'C' => 'bg-amber-500', 'D' => 'bg-red-500'];
@endphp
<x-layouts.app :title="__('reports.carriers.title')">
    @include('reports.partials.toolbar', [
        'title' => __('reports.carriers.title'), 'lede' => __('reports.carriers.lede'),
        'route' => 'reports.carriers', 'exportRoute' => 'reports.carriers.export',
    ])

    <dl class="stat-band" data-report-totals>
        <x-stat :label="__('reports.carriers.carriers')" :value="count($carriers)" icon="truck" accent="violet" data-figure="carriers" />
        <x-stat :label="__('reports.carriers.trips')" :value="$num(BigDecimal::of($trips))" icon="ship" accent="brand" data-figure="trips" />
        <x-stat :label="__('reports.carriers.avg_loss')" :value="$pct($avgLoss, 3)" icon="scale" accent="cyan" :tone="$avgLoss?->isNegative() ? 'warning' : null" data-figure="avg-loss" />
        <x-stat :label="__('reports.carriers.beyond')" :value="$beyond" icon="alert" accent="rose" :tone="$beyond > 0 ? 'warning' : null" data-figure="beyond" />
    </dl>

    {{-- The grade is a rule a reader can recompute, so the rule is on the page. --}}
    <div class="flex items-start gap-3 rounded-2xl border border-violet-200 bg-gradient-to-r from-violet-50 to-white px-4 py-3.5 text-sm" data-grade-rule>
        <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-violet-600/10 text-violet-700" aria-hidden="true">
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a.75.75 0 0 0 0 1.5h.253a.25.25 0 0 1 .244.304l-.459 2.066A1.75 1.75 0 0 0 10.747 15H11a.75.75 0 0 0 0-1.5h-.253a.25.25 0 0 1-.244-.304l.459-2.066A1.75 1.75 0 0 0 9.253 9H9Z" clip-rule="evenodd"/></svg>
        </span>
        <p class="leading-relaxed text-slate-700"><span class="font-semibold text-violet-800">{{ __('reports.carriers.rule_title') }}:</span>
            {{ __('reports.carriers.rule_body', [
                'loss' => $penalties['loss']['points'], 'loss_at' => $num(BigDecimal::of($penalties['loss']['at']), 1),
                'beyond' => $penalties['beyond']['points'], 'beyond_at' => $penalties['beyond']['at'],
                'overdue' => $penalties['overdue']['points'], 'overdue_at' => $penalties['overdue']['at'],
                'overbilled' => $penalties['overbilled']['points'],
            ]) }}</p>
    </div>

    @if ($report['invoicesCapped'])
        <p class="rounded-2xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">{{ __('reports.invoices_capped') }}</p>
    @endif

    @if ($carriers === [])
        <x-card><p class="text-sm text-slate-500">{{ __('reports.carriers.empty') }}</p></x-card>
    @else
        <div class="grid items-start gap-5 xl:grid-cols-2 [&>*]:min-w-0">
            @foreach ($carriers as $carrier)
                <section class="surface overflow-hidden" data-carrier="{{ $carrier['ulid'] }}">
                    <header class="flex items-center gap-4 border-b border-slate-100 px-5 py-4">
                        <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br {{ $gradeTone[$carrier['grade']] }} text-2xl font-bold text-white shadow-md shadow-slate-900/10" data-grade="{{ $carrier['grade'] }}">{{ $carrier['grade'] }}</span>
                        <div class="min-w-0 flex-1">
                            <h3 class="truncate text-base font-semibold text-slate-900">
                                @can('viewAny', App\Models\Counterparty::class)
                                    <a href="{{ route('counterparties.show', $carrier['ulid']) }}" class="hover:text-brand-700">{{ $carrier['name'] }}</a>
                                @else
                                    {{ $carrier['name'] }}
                                @endcan
                            </h3>
                            <div class="mt-1.5 flex items-center gap-2">
                                <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100"><div class="h-full rounded-full {{ $barTone[$carrier['grade']] }}" style="width: {{ $carrier['score'] }}%"></div></div>
                                <span class="text-sm font-semibold tabular-nums text-slate-800" data-score>{{ $carrier['score'] }}</span>
                            </div>
                        </div>
                    </header>

                    <dl class="grid grid-cols-2 gap-x-4 gap-y-4 px-5 py-4 sm:grid-cols-4">
                        <div><dt class="field-label">{{ __('reports.carriers.trips') }}</dt><dd class="mt-0.5 text-lg font-semibold text-slate-900">{{ $num(BigDecimal::of($carrier['trips'])) }}</dd><dd class="text-xs text-slate-500">{{ $carrier['delivered'] }} {{ __('reports.carriers.delivered') }} · {{ $quantities->format($carrier['loaded'], scale: 0) }}</dd></div>
                        <div><dt class="field-label">{{ __('reports.carriers.loss') }}</dt><dd @class(['mt-0.5 text-lg font-semibold', 'text-amber-600' => $carrier['loss']->base->isNegative(), 'text-slate-900' => ! $carrier['loss']->base->isNegative()])>{{ $pct($carrier['lossPct'], 3) }}</dd><dd class="text-xs text-slate-500">{{ $quantities->format($carrier['loss'], App\Domain\Measurement\Enums\UnitOfMeasure::Kilogram, 0) }}</dd></div>
                        <div><dt class="field-label">{{ __('reports.carriers.beyond_short') }}</dt><dd @class(['mt-0.5 text-lg font-semibold', 'text-red-600' => $carrier['beyond'] > 0, 'text-slate-900' => $carrier['beyond'] === 0])>{{ $carrier['beyond'] }}</dd><dd class="text-xs text-slate-500">{{ $pct($carrier['beyondPct'], 1) }}</dd></div>
                        <div><dt class="field-label">{{ __('reports.carriers.overdue') }}</dt><dd @class(['mt-0.5 text-lg font-semibold', 'text-amber-600' => $carrier['overdue'] > 0, 'text-slate-900' => $carrier['overdue'] === 0])>{{ $carrier['overdue'] }}</dd><dd class="text-xs text-slate-500">{{ $pct($carrier['overduePct'], 1) }}</dd></div>
                    </dl>

                    <div class="border-t border-slate-100 px-5 py-4">
                        <p class="field-label">{{ __('reports.carriers.by_rule') }} · {{ $carrier['exceptions'] }} · {{ __('reports.carriers.open', ['count' => $carrier['openExceptions']]) }}</p>
                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @forelse ($carrier['byRule'] as $rule => $count)
                                <span class="inline-flex items-center gap-1 rounded-full bg-slate-100 px-2.5 py-0.5 text-xs text-slate-700 ring-1 ring-inset ring-slate-200">{{ App\Domain\Anomaly\Enums\AnomalyRule::tryFrom($rule)?->label() ?? $rule }} <span class="font-semibold">{{ $count }}</span></span>
                            @empty
                                <span class="text-xs text-slate-400">—</span>
                            @endforelse
                        </div>
                    </div>

                    @if ($canSeeMoney)
                        <div class="grid grid-cols-2 gap-x-4 gap-y-2 border-t border-slate-100 bg-slate-50/60 px-5 py-4 text-sm sm:grid-cols-3" data-carrier-invoices>
                            <div><p class="field-label">{{ __('reports.carriers.billed') }}</p><p class="font-semibold tabular-nums text-slate-900">{{ $carrier['billed']->format() }}</p></div>
                            <div><p class="field-label">{{ __('reports.carriers.expected') }}</p><p class="font-semibold tabular-nums text-slate-900">{{ $carrier['expected']->format() }}</p></div>
                            <div class="col-span-2 sm:col-span-1"><p class="field-label">{{ __('reports.carriers.invoices') }} · {{ $carrier['invoices'] }}</p>
                                <p @class(['font-semibold', 'text-red-600' => $carrier['overbilledInvoices'] > 0, 'text-emerald-700' => $carrier['overbilledInvoices'] === 0])>{{ trans_choice('reports.carriers.overbilled', $carrier['overbilledInvoices'], ['count' => $carrier['overbilledInvoices'], 'amount' => $carrier['overbilledAmount']->format()]) }}</p></div>
                        </div>
                    @endif
                </section>
            @endforeach
        </div>
    @endif

    @if ($canSeeMoney && $report['unconverted'] > 0)
        <p class="text-xs text-slate-500">{{ trans_choice('reports.unconverted_count', $report['unconverted'], ['count' => $report['unconverted']]) }}</p>
    @endif
</x-layouts.app>
