{{-- Weighbridge inputs bound to an Alpine object ($model) of the offline capture component. --}}
@php
    $field = 'mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 sm:text-sm';
    $label = 'block text-sm font-medium text-slate-700';
@endphp
<p class="text-xs text-slate-500">{{ __('trips.hints.weights') }}</p>
<div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
    @foreach (['gross', 'tare', 'net'] as $weight)
        <div>
            <label for="{{ $prefix }}-{{ $weight }}" class="{{ $label }}">{{ __('trips.fields.'.$weight) }}</label>
            <input id="{{ $prefix }}-{{ $weight }}" x-model="{{ $model }}.{{ $weight }}" inputmode="decimal" pattern="[0-9]+([.][0-9]{1,3})?" class="{{ $field }}">
        </div>
    @endforeach
    <div>
        <label for="{{ $prefix }}-unit" class="{{ $label }}">{{ __('trips.fields.unit') }}</label>
        <select id="{{ $prefix }}-unit" x-model="{{ $model }}.unit" class="{{ $field }}">
            <template x-for="(text, value) in boot?.units || {}" :key="value"><option :value="value" x-text="text" :selected="value === {{ $model }}.unit"></option></template>
        </select>
    </div>
</div>
<div class="grid gap-3 sm:grid-cols-2">
    <div>
        <label for="{{ $prefix }}-measured" class="{{ $label }}">{{ __('trips.fields.measured_at') }}</label>
        <input id="{{ $prefix }}-measured" type="datetime-local" x-model="{{ $model }}.measured_at" required class="{{ $field }}">
    </div>
    <div>
        <label for="{{ $prefix }}-ticket" class="{{ $label }}">{{ __('trips.fields.ticket_number') }}</label>
        <input id="{{ $prefix }}-ticket" x-model="{{ $model }}.ticket_number" inputmode="numeric" maxlength="60" class="{{ $field }}">
    </div>
</div>
