<x-layouts.app :title="__('finance.pnl.title').' · '.$operation->reference">
    <x-operation-nav :operation="$operation" current="pnl" />

    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <p class="text-sm text-slate-600">{{ __('finance.pnl.subtitle', ['currency' => $pnl->currency]) }}</p>
        </div>
        <form method="GET" action="{{ route('operations.pnl', $operation) }}" class="flex items-end gap-2">
            <div class="w-44"><x-input type="date" name="as_of" :label="__('finance.pnl.as_of')" :value="$asOf->toDateString()" :max="$today" /></div>
            <x-button variant="secondary" data-revalue>{{ __('finance.pnl.revalue') }}</x-button>
            @can('exportCloseOut', $operation)
                <x-button variant="secondary" :href="route('operations.close-out', $operation)" data-close-out><svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.75 2.75a.75.75 0 0 0-1.5 0v8.614L6.295 8.235a.75.75 0 1 0-1.09 1.03l4.25 4.5a.75.75 0 0 0 1.09 0l4.25-4.5a.75.75 0 0 0-1.09-1.03l-2.955 3.129V2.75Z"/><path d="M3.5 12.75a.75.75 0 0 0-1.5 0v2.5A2.75 2.75 0 0 0 4.75 18h10.5A2.75 2.75 0 0 0 18 15.25v-2.5a.75.75 0 0 0-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5Z"/></svg>{{ __('documents.pdf.download_close_out') }}</x-button>
            @endcan
        </form>
    </div>

    @error('as_of')<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror

    <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <dt class="text-xs text-slate-500">{{ __('finance.pnl.revenue') }}</dt>
            <dd class="mt-1 text-xl font-semibold tabular-nums" data-pnl-revenue>{{ $pnl->revenue->format() }}</dd>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <dt class="text-xs text-slate-500">{{ __('finance.pnl.costs') }}</dt>
            <dd class="mt-1 text-xl font-semibold tabular-nums" data-pnl-cost>{{ $pnl->cost->format() }}</dd>
            @if (! $pnl->credit->isZero())<dd class="mt-1 text-xs text-emerald-700" data-pnl-credit>{{ __('finance.pnl.credits', ['amount' => $pnl->credit->format()]) }}</dd>@endif
        </div>
        <div class="col-span-2 rounded-xl border border-slate-200 bg-white p-4">
            <dt class="text-xs text-slate-500">{{ __('finance.pnl.result') }}</dt>
            <dd @class(['mt-1 text-2xl font-semibold tabular-nums', 'text-red-700' => $pnl->result->isNegative()]) data-pnl-result>{{ $pnl->result->format() }}</dd>
            <dd class="mt-1 text-xs text-slate-500">
                {{ $pnl->marginPct !== null ? __('finance.pnl.margin', ['pct' => $pnl->marginPct->toString()]) : __('finance.pnl.no_revenue') }}
            </dd>
        </div>
    </dl>

    <x-card :title="__('finance.pnl.fx_title')" :description="__('finance.pnl.fx_help', ['date' => $asOf->toDateString()])">
        <dl class="grid gap-3 sm:grid-cols-3">
            <div><dt class="text-xs text-slate-500">{{ __('finance.pnl.result_historical') }}</dt><dd class="mt-1 font-semibold tabular-nums">{{ $pnl->result->format() }}</dd></div>
            <div>
                <dt class="text-xs text-slate-500">{{ __('finance.pnl.fx_line') }}</dt>
                <dd @class(['mt-1 font-semibold tabular-nums', 'text-red-700' => $pnl->fxEffect->isNegative(), 'text-emerald-700' => ! $pnl->fxEffect->isNegative() && $pnl->hasFxEffect()]) data-pnl-fx>{{ $pnl->fxEffect->format() }}</dd>
            </div>
            <div><dt class="text-xs text-slate-500">{{ __('finance.pnl.result_closing') }}</dt><dd class="mt-1 font-semibold tabular-nums" data-pnl-closing>{{ $pnl->resultAtClosing->format() }}</dd></div>
        </dl>
        @if (! $pnl->hasFxEffect())
            <p class="mt-3 text-sm text-slate-500" data-no-fx>{{ __('finance.pnl.no_fx') }}</p>
        @endif

        @if ($pnl->exposure !== [])
            <div class="mt-4 overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <caption class="pb-2 text-left text-xs uppercase tracking-wide text-slate-500">{{ __('finance.pnl.exposure') }}</caption>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($pnl->exposure as $code => $net)
                            <tr data-exposure="{{ $code }}">
                                <td class="px-2 py-2.5 font-medium text-slate-700">{{ $code }}</td>
                                <td class="px-2 py-2.5 text-right tabular-nums">{{ App\Domain\Money\ValueObjects\Money::of($net, $code)->format() }}</td>
                                <td class="px-2 py-2.5 text-xs text-slate-500">{{ $code === $pnl->currency ? __('finance.pnl.no_fx_risk') : __('finance.pnl.fx_risk') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>

    @if ($pnl->unconverted !== [])
        <div role="alert" class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" data-pnl-unconverted>
            {{ __('finance.pnl.unconverted', ['count' => count($pnl->unconverted)]) }}
            <ul class="mt-2 list-inside list-disc">
                @foreach ($pnl->unconverted as $line)
                    <li>{{ $line->label }} · {{ $line->original->format() }}</li>
                @endforeach
            </ul>
            <a href="{{ route('settings.exchange-rates.index') }}" class="mt-2 inline-block font-semibold underline">{{ __('finance.pnl.add_rate') }}</a>
        </div>
    @endif

    @foreach (['revenue', 'cost', 'credit'] as $section)
        @php
            $rows = $pnl->section($section);
        @endphp
        @if ($rows !== [])
            <x-card :title="__('finance.pnl.sections.'.$section)">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[34rem] text-left text-sm">
                        <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-2 py-2.5">{{ __('finance.pnl.fields.line') }}</th>
                                <th class="px-2 py-2.5">{{ __('finance.fields.incurred_on') }}</th>
                                <th class="px-2 py-2.5 text-right">{{ __('finance.original_currency') }}</th>
                                <th class="px-2 py-2.5 text-right">{{ __('finance.pnl.fields.at_own_rate') }}</th>
                                <th class="px-2 py-2.5 text-right">{{ __('finance.pnl.fields.at_report_rate') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($rows as $line)
                                <tr data-pnl-line="{{ $section }}">
                                    <td class="px-2 py-2.5">
                                        <span class="font-medium text-slate-800">{{ $line->label }}</span>
                                        <br><span class="text-xs text-slate-500">{{ $line->category?->label() ?? __('finance.pnl.sections.revenue') }}@if ($line->note) · {{ $line->note }}@endif</span>
                                    </td>
                                    <td class="whitespace-nowrap px-2 py-1 text-slate-600">{{ $line->on->toDateString() }}</td>
                                    <td class="whitespace-nowrap px-2 py-1 text-right tabular-nums">{{ $line->original->format() }}</td>
                                    <td class="whitespace-nowrap px-2 py-1 text-right tabular-nums">
                                        {{ $line->historical?->converted->format() ?? '—' }}
                                        @if ($line->historical?->rate)<span class="block text-xs text-slate-500">{{ __('finance.pnl.rate', ['base' => $line->historical->rate->base, 'quote' => $line->historical->rate->quote, 'rate' => rtrim(rtrim($line->historical->rate->rate->toString(), '0'), '.'), 'source' => $line->historical->rate->source]) }}</span>@endif
                                    </td>
                                    <td class="whitespace-nowrap px-2 py-1 text-right tabular-nums">
                                        {{ $line->closing?->converted->format() ?? '—' }}
                                        @php
                                            $fx = $line->fxEffect();
                                        @endphp
                                        @if ($fx !== null && ! $fx->isZero())<span @class(['block text-xs', 'text-red-700' => $fx->isNegative(), 'text-emerald-700' => ! $fx->isNegative()])>{{ $fx->format() }}</span>@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        @endif
    @endforeach

    @include('finance.partials.responsibility')

    <p class="text-xs text-slate-500">{{ __('finance.pnl.footnote') }}</p>
</x-layouts.app>
