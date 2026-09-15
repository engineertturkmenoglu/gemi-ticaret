{{-- Weighbridge inputs; $prefix makes ids unique when several forms share a page. --}}
<p class="text-xs text-slate-500">{{ __('trips.hints.weights') }}</p>
<div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
    <x-input :id="$prefix.'-gross'" name="gross" inputmode="decimal" :label="__('trips.fields.gross')" />
    <x-input :id="$prefix.'-tare'" name="tare" inputmode="decimal" :label="__('trips.fields.tare')" />
    <x-input :id="$prefix.'-net'" name="net" inputmode="decimal" :label="__('trips.fields.net')" />
    <x-select :id="$prefix.'-unit'" name="unit" :label="__('trips.fields.unit')" :options="$units" :selected="$unit" />
</div>
<div class="grid gap-3 sm:grid-cols-2">
    <x-input :id="$prefix.'-measured'" name="measured_at" type="datetime-local" :label="__('trips.fields.measured_at')" :value="$nowLocal" required />
    <x-input :id="$prefix.'-ticket'" name="ticket_number" :label="__('trips.fields.ticket_number')" inputmode="numeric" optional />
</div>
<div>
    <x-input :id="$prefix.'-photo'" name="photo" type="file" accept="image/*" capture="environment" :label="__('evidence.photo')" :hint="__('evidence.attach_help')" optional />
</div>
