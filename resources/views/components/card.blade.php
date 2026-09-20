@props(['title' => null, 'description' => null, 'eyebrow' => null])

{{-- One surface, one hairline. Depth is spent on the few things that need lifting, not on every block. --}}
<section {{ $attributes->class('rounded-xl border border-slate-200 bg-white p-5 sm:p-6') }}>
    @if ($title || $eyebrow)
        <header class="mb-5">
            @if ($eyebrow)
                <p class="eyebrow mb-1.5">{{ $eyebrow }}</p>
            @endif
            @if ($title)
                <h2 class="text-lg font-semibold text-slate-900">{{ $title }}</h2>
            @endif
            @if ($description)
                <p class="mt-1.5 max-w-2xl text-sm leading-relaxed text-slate-500">{{ $description }}</p>
            @endif
        </header>
    @endif
    {{ $slot }}
</section>
