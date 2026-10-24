@props(['variant' => 'primary', 'type' => 'submit', 'href' => null])

@php
    $classes = [
        'inline-flex min-h-[46px] items-center justify-center gap-2 rounded-lg px-4 py-2 text-sm font-semibold transition-all sm:min-h-[42px]',
        'focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:opacity-50',
        match ($variant) {
            'secondary' => 'border border-slate-200 bg-white text-slate-700 shadow-sm shadow-slate-900/[0.04] hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900 focus-visible:ring-brand-500',
            'danger' => 'bg-red-600 text-white shadow-sm shadow-red-900/20 hover:bg-red-700 focus-visible:ring-red-500',
            'link' => 'min-h-0 px-0 py-0 text-brand-600 underline-offset-4 hover:underline focus-visible:ring-brand-500',
            default => 'bg-brand-600 text-white shadow-sm shadow-brand-900/20 hover:bg-brand-700 focus-visible:ring-brand-500',
        },
    ];
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
