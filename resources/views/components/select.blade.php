@props([
    'name',
    'label',
    'options' => [],
    'selected' => null,
    'bag' => 'default',
    'hint' => null,
    'placeholder' => null,
])

@php
    $id = $attributes->get('id', $name);
    $error = $errors->getBag($bag)->first($name);
    $current = (string) old($name, $selected);
@endphp

<div>
    <label for="{{ $id }}" class="block text-sm font-medium text-slate-800">{{ $label }}</label>
    <select
        id="{{ $id }}"
        name="{{ $name }}"
        @if ($hint || $error) aria-describedby="{{ $hint ? $id.'-hint' : '' }} {{ $error ? $id.'-error' : '' }}" @endif
        @if ($error) aria-invalid="true" @endif
        {{ $attributes->except('id')->class([
            'mt-1 block w-full rounded-lg border bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] sm:text-sm',
            'focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30',
            'border-red-400' => $error,
            'border-slate-300 hover:border-slate-400' => ! $error,
        ]) }}
    >
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $value => $text)
            <option value="{{ $value }}" @selected($current === (string) $value)>{{ $text }}</option>
        @endforeach
    </select>
    @if ($hint)
        <p id="{{ $id }}-hint" class="mt-1.5 text-xs leading-relaxed text-slate-500">{{ $hint }}</p>
    @endif
    @if ($error)
        <p id="{{ $id }}-error" class="mt-1 text-sm text-red-600">{{ $error }}</p>
    @endif
</div>
