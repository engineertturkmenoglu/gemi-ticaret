@php
    // Each report as a door: what it reads, the questions it answers, and a colour of its own.
    $reports = [
        ['profitability', 'reports.profitability', 'from-emerald-500 to-emerald-700', 'M2.25 18 9 11.25l4.306 4.306a11.95 11.95 0 0 1 5.814-5.518l2.74-1.22m0 0-5.94-2.281m5.94 2.28-2.28 5.941'],
        ['carriers', 'reports.carriers', 'from-violet-500 to-violet-700', 'M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12'],
        ['demurrage', 'reports.demurrage', 'from-amber-500 to-orange-600', 'M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z'],
        ['transit_loss', 'reports.transit-loss', 'from-sky-500 to-brand-600', 'M2.25 6 9 12.75l4.286-4.286a11.948 11.948 0 0 1 4.306 6.43l.776 2.898m0 0 3.182-5.511m-3.182 5.51-5.511-3.181'],
    ];
@endphp
<x-layouts.app :title="__('reports.title')">
    <x-page-header :title="__('reports.title')" :lede="__('reports.lede')" />

    @unless ($canSeeMoney)
        <p class="rounded-2xl border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900" data-money-hidden>{{ __('reports.money_hidden') }}</p>
    @endunless

    <div class="grid gap-5 md:grid-cols-2" data-report-hub>
        @foreach ($reports as [$key, $route, $gradient, $icon])
            <a href="{{ route($route) }}" class="surface group flex flex-col gap-4 p-5 transition-shadow hover:shadow-lift sm:p-6" data-report="{{ $key }}">
                <div class="flex items-start gap-4">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br {{ $gradient }} text-white shadow-md shadow-slate-900/10" aria-hidden="true">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                    </span>
                    <div class="min-w-0">
                        <h3 class="text-lg font-semibold text-slate-900 group-hover:text-brand-700">{{ __('reports.hub.'.$key.'.title') }}</h3>
                        <p class="mt-1 text-sm leading-relaxed text-slate-600">{{ __('reports.hub.'.$key.'.body') }}</p>
                    </div>
                </div>
                <div class="mt-auto rounded-xl bg-slate-50 px-4 py-3 ring-1 ring-inset ring-slate-100">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">{{ __('reports.hub.answers') }}</p>
                    <p class="mt-1 text-sm text-slate-700">{{ __('reports.hub.'.$key.'.questions') }}</p>
                </div>
                <span class="inline-flex items-center gap-1 text-sm font-semibold text-brand-600 group-hover:text-brand-800">
                    {{ __('reports.open') }}
                    <svg class="h-4 w-4 transition-transform group-hover:translate-x-0.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.22 5.22a.75.75 0 0 1 1.06 0l4.25 4.25a.75.75 0 0 1 0 1.06l-4.25 4.25a.75.75 0 0 1-1.06-1.06L11.94 10 8.22 6.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>
                </span>
            </a>
        @endforeach
    </div>
</x-layouts.app>
