@props(['variant' => 'primary', 'type' => 'submit', 'href' => null])

@php
    $classes = [
        'inline-flex min-h-11 items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold transition-colors',
        'focus:outline-none focus-visible:ring-2 focus-visible:ring-offset-2 disabled:opacity-50',
        match ($variant) {
            'secondary' => 'border border-slate-300 bg-white text-slate-800 shadow-sm shadow-slate-900/[0.03] hover:border-slate-400 hover:bg-slate-50 focus-visible:ring-brand-500',
            'danger' => 'bg-red-700 text-white hover:bg-red-800 focus-visible:ring-red-600',
            'link' => 'min-h-0 px-0 py-0 text-brand-600 underline-offset-4 hover:underline focus-visible:ring-brand-500',
            default => 'bg-brand-600 text-white shadow-sm shadow-brand-900/10 hover:bg-brand-700 focus-visible:ring-brand-500',
        },
    ];
@endphp

@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
