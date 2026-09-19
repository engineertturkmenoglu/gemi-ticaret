{{-- Case details form; $values is a CaseData. --}}
@php
    // $values is a CaseData draft; an edit form fills it from the case, so the rate arrives either way.
    $bookedRate = $values?->exchangeRate;
    $q = $values?->quantity;
    $qUnit = $q ? app(App\Domain\Measurement\Services\QuantityFormatter::class)->preferredUnit($q->dimension) : null;
@endphp
<div class="grid gap-3 sm:grid-cols-2">
    <x-select name="type" :label="__('cases.fields.type')" :options="$types" :selected="old('type', $values?->type->value)" />
    <x-select name="direction" :label="__('cases.fields.direction_claim')" :options="collect(App\Domain\Cases\Enums\ClaimDirection::cases())->mapWithKeys(fn ($d) => [$d->value => $d->label()])->all()" :selected="old('direction', $values?->direction->value)" />
    <x-input name="title" :label="__('cases.fields.title')" :value="old('title', $values?->title)" required maxlength="200" />
    <x-select name="counterparty" :label="__('cases.fields.counterparty')" :options="$counterparties" :selected="old('counterparty', $values?->counterparty?->ulid)" :placeholder="__('ui.none')" />
    <x-select name="owner" :label="__('cases.fields.owner')" :options="$members" :selected="old('owner', $values?->owner?->ulid)" :placeholder="__('ui.none')" />
    <x-input name="currency" :label="__('cases.fields.currency')" :value="old('currency', $values?->currency)" maxlength="3" required autocapitalize="characters" />
    <x-input name="exchange_rate" inputmode="decimal" :label="__('cases.fields.exchange_rate')" :value="old('exchange_rate', $bookedRate)" :hint="__('cases.hints.exchange_rate')" optional />
    <x-input name="time_bar_on" type="date" :label="__('cases.fields.time_bar_on')" :value="old('time_bar_on', $values?->timeBarOn?->format('Y-m-d'))" :hint="__('cases.hints.time_bar')" optional />
    <x-input name="amount_detected" inputmode="decimal" :label="__('cases.fields.amount_detected')" :value="old('amount_detected', $values?->amountDetected)" optional />
    <x-input name="amount_claimed" inputmode="decimal" :label="__('cases.fields.amount_claimed')" :value="old('amount_claimed', $values?->amountClaimed)" optional />
    <x-input name="quantity" inputmode="decimal" :label="__('cases.fields.quantity')" :value="old('quantity', $q && $qUnit ? (string) $q->in($qUnit, 3) : null)" optional />
    <x-select name="quantity_unit" :label="__('quantities.fields.unit')" :options="$units" :selected="old('quantity_unit', $qUnit?->value)" :placeholder="__('ui.none')" />
</div>
<div>
    <label for="description" class="block text-sm font-medium text-slate-700">{{ __('cases.fields.description') }}</label>
    <textarea id="description" name="description" rows="4" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 sm:text-sm">{{ old('description', $values?->description) }}</textarea>
</div>
