@props(['title' => null, 'description' => null])

<section {{ $attributes->class('rounded-xl border border-slate-200 bg-white p-4 shadow-sm sm:p-6') }}>
    @if ($title)
        <header class="mb-4">
            <h2 class="text-base font-semibold text-slate-900">{{ $title }}</h2>
            @if ($description)
                <p class="mt-1 text-sm text-slate-500">{{ $description }}</p>
            @endif
        </header>
    @endif
    {{ $slot }}
</section>
