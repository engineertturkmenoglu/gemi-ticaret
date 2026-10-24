{{-- An illustration of the live board, labelled as a sample: what a ship under way looks like in CargoFlow.
     Not company data — it is drawn here for people who have not signed in. The ring and the bars rest at their
     values; on a page with motion they grow into them. --}}
@php
    $ring = 2 * M_PI * 34;
    $pct = 62;
@endphp
<div class="relative rounded-2xl bg-white/[0.08] p-5 ring-1 ring-white/15 backdrop-blur-md sm:p-6" aria-label="{{ __('welcome.sample.label') }}">
    <div class="flex items-center justify-between gap-3">
        <div class="flex min-w-0 items-center gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-400 to-brand-600 shadow-md" aria-hidden="true">
                <svg class="h-5 w-5 text-white" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5 12 9l8.25 4.5M5.25 12.75 6 18.75m12.75-6L18 18.75M12 9V3.75m0 0h3m-3 0H9M2.25 20.25c1.5 0 1.5-1.5 3-1.5s1.5 1.5 3 1.5 1.5-1.5 3-1.5 1.5 1.5 3 1.5 1.5-1.5 3-1.5 1.5 1.5 3 1.5"/></svg>
            </span>
            <div class="min-w-0">
                <p class="truncate font-semibold text-white">{{ __('welcome.sample.vessel') }}</p>
                <p class="truncate text-xs text-white/60">{{ __('welcome.sample.route') }}</p>
            </div>
        </div>
        <div class="flex shrink-0 flex-col items-end gap-1.5 sm:flex-row sm:items-center sm:gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-400/15 px-2.5 py-0.5 text-[11px] font-semibold text-emerald-300 ring-1 ring-emerald-300/30">
                <span class="relative flex h-1.5 w-1.5"><span class="cf-ping absolute inline-flex h-full w-full rounded-full bg-emerald-300"></span><span class="relative inline-flex h-1.5 w-1.5 rounded-full bg-emerald-300"></span></span>
                {{ __('welcome.sample.status') }}
            </span>
            <span class="rounded-full bg-white/10 px-2 py-0.5 text-[10px] font-medium uppercase tracking-wide text-white/55">{{ __('welcome.sample.label') }}</span>
        </div>
    </div>

    <div class="mt-5 flex items-center gap-5">
        <div class="relative h-24 w-24 shrink-0">
            <svg class="h-24 w-24 -rotate-90" viewBox="0 0 80 80" aria-hidden="true">
                <circle cx="40" cy="40" r="34" fill="none" stroke="currentColor" stroke-width="8" class="text-white/10"/>
                <circle cx="40" cy="40" r="34" fill="none" stroke-width="8" stroke-linecap="round" stroke="url(#sample-ring-{{ $id ?? 'a' }})"
                        class="cf-ring-anim" style="--cf-ring-full: {{ $ring }}"
                        stroke-dasharray="{{ $ring }}" stroke-dashoffset="{{ $ring * (1 - $pct / 100) }}"/>
                <defs><linearGradient id="sample-ring-{{ $id ?? 'a' }}" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="#6090fa"/><stop offset="100%" stop-color="#06b6d4"/></linearGradient></defs>
            </svg>
            <div class="absolute inset-0 flex flex-col items-center justify-center">
                <span class="text-xl font-semibold tabular-nums text-white"><span data-count-to="{{ $pct }}">{{ $pct }}</span>%</span>
                <span class="text-[9px] uppercase tracking-wide text-white/50">{{ __('welcome.sample.discharged') }}</span>
            </div>
        </div>
        <dl class="grid flex-1 grid-cols-2 gap-x-4 gap-y-3 text-sm" data-count-group>
            <div><dt class="text-[11px] text-white/55">{{ __('welcome.sample.rate') }}</dt><dd class="font-semibold tabular-nums text-brass-300">8.420 t</dd></div>
            <div><dt class="text-[11px] text-white/55">{{ __('welcome.sample.demurrage') }}</dt><dd class="font-semibold tabular-nums text-amber-300">$0</dd></div>
            <div><dt class="text-[11px] text-white/55">{{ __('welcome.sample.variance') }}</dt><dd class="font-semibold tabular-nums text-white">−0,07 %</dd></div>
            <div><dt class="text-[11px] text-white/55">{{ __('welcome.sample.trucks') }}</dt><dd class="font-semibold tabular-nums text-white"><span data-count-to="24">24</span></dd></div>
        </dl>
    </div>

    {{-- A small strip of twelve months, the way the dashboard draws them. --}}
    <div class="mt-5 flex h-14 items-end gap-1.5" aria-hidden="true">
        @foreach ([28, 42, 35, 55, 48, 62, 58, 70, 66, 78, 74, 88] as $height)
            <div class="cf-bar flex-1 rounded-t bg-gradient-to-t from-brand-500/80 to-brass-400/90" style="height: {{ $height }}%; --i: {{ $loop->index }}"></div>
        @endforeach
    </div>
</div>
