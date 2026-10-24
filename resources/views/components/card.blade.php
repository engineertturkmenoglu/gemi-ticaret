@props(['title' => null, 'description' => null, 'eyebrow' => null])

{{-- One surface: a hairline and a soft shadow, the same on every screen. --}}
<section {{ $attributes->class('surface p-5 sm:p-6') }}>
    @if ($title || $eyebrow)
        <header class="mb-5 border-b border-slate-100 pb-4">
            @if ($eyebrow)
                <p class="eyebrow mb-1.5">{{ $eyebrow }}</p>
            @endif
            @if ($title)
                <h2 class="flex items-center gap-2.5 text-base font-semibold text-slate-900 sm:text-[17px]">
                    <span class="h-4 w-1 shrink-0 rounded-full bg-gradient-to-b from-brand-500 to-brass-500" aria-hidden="true"></span>
                    {{ $title }}
                </h2>
            @endif
            @if ($description)
                <p class="mt-1 max-w-3xl text-sm leading-relaxed text-slate-500">{{ $description }}</p>
            @endif
        </header>
    @endif
    {{ $slot }}
</section>
