<div class="grid gap-3 md:grid-cols-2">
    <x-input :id="$prefix.'-name'" name="name" :label="__('counterparties.contacts.name')" :value="$contact?->name" required />
    <x-input :id="$prefix.'-position'" name="position" :label="__('counterparties.contacts.position')" :value="$contact?->position" optional />
    <x-input :id="$prefix.'-email'" name="email" type="email" :label="__('counterparties.contacts.email')" :value="$contact?->email" optional />
    <x-input :id="$prefix.'-phone'" name="phone" type="tel" :label="__('counterparties.contacts.phone')" :value="$contact?->phone" optional />
</div>
<label class="mt-3 flex min-h-11 items-center gap-2 text-sm text-slate-700">
    <input type="hidden" name="is_primary" value="0">
    <input type="checkbox" name="is_primary" value="1" class="h-4 w-4 rounded border-slate-300" @checked(old('is_primary', $contact?->is_primary))>
    {{ __('counterparties.contacts.primary') }}
</label>
<x-button class="mt-3">{{ __('ui.save') }}</x-button>
