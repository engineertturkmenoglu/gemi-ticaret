@props(['label', 'value', 'note' => null, 'tone' => null, 'href' => null])

@php
    $valueClass = match ($tone) {
        'warning' => 'stat-value text-amber-800',
        'critical' => 'stat-value text-red-700',
        default => 'stat-value',
    };
@endphp

{{-- One figure inside a band: its label, the number, and the line that qualifies it. --}}
<{{ $href ? 'a' : 'div' }} @if ($href) href="{{ $href }}" class="stat-band-item" @endif {{ $attributes }}>
    <span class="field-label">{{ $label }}</span>
    <span class="{{ $valueClass }}">{{ $value }}</span>
    @if ($note)
        <span class="stat-note">{{ $note }}</span>
    @endif
    {{ $slot }}
</{{ $href ? 'a' : 'div' }}>
