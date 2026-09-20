@props(['title' => null, 'eyebrow' => null, 'lede' => null])

{{-- Every screen opens the same way: what it is, what it is for, and what you can do here. --}}
<div {{ $attributes->class('flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between') }}>
    <div class="min-w-0">
        @if ($eyebrow)
            <p class="eyebrow">{{ $eyebrow }}</p>
        @endif
        @if ($title)
            <h2 @class(['page-title', 'mt-1' => $eyebrow])>{{ $title }}</h2>
        @endif
        @if ($lede)
            <p class="page-lede mt-2">{{ $lede }}</p>
        @endif
        {{ $slot }}
    </div>

    @isset($actions)
        <div class="flex flex-wrap gap-2 lg:justify-end">{{ $actions }}</div>
    @endisset
</div>
