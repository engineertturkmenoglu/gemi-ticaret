@props(['title' => null, 'description' => null, 'eyebrow' => null])

<section {{ $attributes->class('rounded-xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-900/[0.03] sm:p-6') }}>
    @if ($title || $eyebrow)
        <header class="mb-4">
            @if ($eyebrow)
                <p class="eyebrow mb-1">{{ $eyebrow }}</p>
            @endif
            @if ($title)
                <h2 class="text-lg font-semibold text-slate-900">{{ $title }}</h2>
            @endif
            @if ($description)
                <p class="mt-1 text-sm text-slate-500">{{ $description }}</p>
            @endif
        </header>
    @endif
    {{ $slot }}
</section>
