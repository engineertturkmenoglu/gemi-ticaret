{{-- The head of every report: where you are, what it reads, the filters and the way out as a spreadsheet.
     The filter form is a plain GET form, so it answers as you change it. --}}
<div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
    <div class="min-w-0">
        <a href="{{ route('reports.index') }}" class="inline-flex items-center gap-1 text-sm font-medium text-brand-600 hover:text-brand-800">
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M11.78 5.22a.75.75 0 0 1 0 1.06L8.06 10l3.72 3.72a.75.75 0 1 1-1.06 1.06l-4.25-4.25a.75.75 0 0 1 0-1.06l4.25-4.25a.75.75 0 0 1 1.06 0Z" clip-rule="evenodd"/></svg>
            {{ __('reports.back') }}
        </a>
        <h2 class="page-title mt-1">{{ $title }}</h2>
        <p class="page-lede mt-1.5">{{ $lede }}</p>
    </div>
    @if ($canExport)
        <x-button variant="secondary" :href="route($exportRoute, $query)" data-report-export>
            <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.75 2.75a.75.75 0 0 0-1.5 0v8.614L6.295 8.235a.75.75 0 1 0-1.09 1.03l4.25 4.5a.75.75 0 0 0 1.09 0l4.25-4.5a.75.75 0 0 0-1.09-1.03l-2.955 3.129V2.75Z"/><path d="M3.5 12.75a.75.75 0 0 0-1.5 0v2.5A2.75 2.75 0 0 0 4.75 18h10.5A2.75 2.75 0 0 0 18 15.25v-2.5a.75.75 0 0 0-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5Z"/></svg>
            {{ __('reports.export_csv') }}
        </x-button>
    @endif
</div>

<form method="GET" action="{{ route($route) }}" class="surface grid gap-3 p-4 sm:grid-cols-2 sm:p-5 lg:grid-cols-[14rem_14rem_14rem_1fr] lg:items-end" data-report-filters>
    <x-select name="window" :label="__('reports.filter.window')" :options="$windows" :selected="$filters['window']->value" />
    @if ($withCommodity ?? false)
        <x-select name="commodity" :label="__('reports.filter.commodity')" :options="$commodityOptions" :selected="$filters['commodity']" :placeholder="__('reports.filter.all_commodities')" />
    @endif
    @if ($withCarrier ?? false)
        <x-select name="carrier" :label="__('reports.filter.carrier')" :options="$carrierOptions ?? []" :selected="$filters['carrier']" :placeholder="__('reports.filter.all_carriers')" />
    @endif
    <noscript><x-button variant="secondary">{{ __('ui.filter') }}</x-button></noscript>
</form>

@unless ($canSeeMoney)
    <p class="rounded-2xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900" data-money-hidden>{{ __('reports.money_hidden') }}</p>
@endunless
