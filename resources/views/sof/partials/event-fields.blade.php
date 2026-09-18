{{-- Shared fields for recording and correcting an SOF event. $event is null when recording. --}}
@php
    $prefix = $event ? 'event-'.$event->ulid : 'new';
    $toLocal = fn ($instant) => $instant?->setTimezone($zone)->format('Y-m-d\TH:i');
    $selectedType = old('type', $event?->type->ulid);
    $isPeriod = $event?->type->is_period ?? false;
@endphp
<div class="grid gap-3 md:grid-cols-2" x-data="{ period: @js($isPeriod) }">
    <input type="hidden" name="port_side" value="{{ $side->value }}">
    <div class="md:col-span-2">
        <label for="{{ $prefix }}-type" class="block text-sm font-medium text-slate-700">{{ __('sof.fields.type') }}</label>
        <select id="{{ $prefix }}-type" name="type" required @change="period = $event.target.selectedOptions[0]?.dataset.period === '1'"
                class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base sm:text-sm">
            @unless ($event)<option value=""></option>@endunless
            @foreach ($types as $type)
                <option value="{{ $type->ulid }}" data-period="{{ $type->is_period ? '1' : '0' }}" @selected($selectedType === $type->ulid)>
                    {{ $type->category->label() }} — {{ $type->label() }}@unless ($type->isGlobal()) ({{ __('sof.custom') }})@endunless
                </option>
            @endforeach
        </select>
        @error('type') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
    </div>
    <x-input :id="$prefix.'-occurred'" name="occurred_at" type="datetime-local" :label="__('sof.fields.occurred_at')" :value="$toLocal($event?->occurred_at) ?? $nowLocal" required />
    <div x-show="period" x-cloak>
        <x-input :id="$prefix.'-ended'" name="ended_at" type="datetime-local" :label="__('sof.fields.ended_at')" :value="$toLocal($event?->ended_at)" x-bind:disabled="!period" optional />
    </div>
    <x-select :id="$prefix.'-confidence'" name="confidence" :label="__('sof.fields.confidence')" :options="$confidenceOptions" :selected="$event?->confidence->value ?? 'confirmed'" />
    <x-select :id="$prefix.'-document'" name="source_document" :label="__('sof.fields.source_document')" :options="$documents" :selected="$event?->sourceDocument?->ulid" :placeholder="__('ui.none')" />
    <div class="md:col-span-2">
        <label for="{{ $prefix }}-remarks" class="block text-sm font-medium text-slate-700">{{ __('sof.fields.remarks') }}</label>
        <textarea id="{{ $prefix }}-remarks" name="remarks" rows="2" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 sm:text-sm">{{ $event?->remarks }}</textarea>
    </div>
    @if ($event)
        <div class="md:col-span-2">
            <x-input :id="$prefix.'-reason'" name="reason" :label="__('sof.fields.reason')" minlength="5" required />
        </div>
    @endif
</div>
