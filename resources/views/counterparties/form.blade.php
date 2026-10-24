<x-layouts.app :title="$counterparty ? __('counterparties.edit') : __('counterparties.new')">
    <form method="POST" action="{{ $counterparty ? route('counterparties.update', $counterparty) : route('counterparties.store') }}" class="space-y-6">
        @csrf
        @if ($counterparty) @method('PUT') @endif

        <x-card>
            <div class="grid gap-4 md:grid-cols-2">
                <x-input name="name" :label="__('counterparties.fields.name')" :value="$counterparty?->name" maxlength="150" required />
                <x-input name="legal_name" :label="__('counterparties.fields.legal_name')" :value="$counterparty?->legal_name" optional />
                <x-select name="country_code" :label="__('counterparties.fields.country_code')" :options="$countries" :selected="$counterparty?->country_code" :placeholder="__('ui.none')" />
                <x-input name="tax_number" :label="__('counterparties.fields.tax_number')" :value="$counterparty?->tax_number" optional />
                <x-input name="registration_number" :label="__('counterparties.fields.registration_number')" :value="$counterparty?->registration_number" optional />
                <x-input name="email" type="email" :label="__('counterparties.fields.email')" :value="$counterparty?->email" optional />
                <x-input name="phone" type="tel" :label="__('counterparties.fields.phone')" :value="$counterparty?->phone" optional />
                <x-input name="website" type="url" :label="__('counterparties.fields.website')" :value="$counterparty?->website" optional />
            </div>
        </x-card>

        <x-card :title="__('counterparties.fields.types')">
            @error('types') <p role="alert" class="mb-2 text-sm text-red-600">{{ $message }}</p> @enderror
            @php
                $checkedTypes = (array) old('types', $selectedTypes);
            @endphp
            <div class="grid grid-cols-1 gap-1 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ($typeOptions as $value => $label)
                    <label class="flex min-h-11 items-center gap-3 rounded-lg px-2 text-sm hover:bg-slate-50">
                        <input type="checkbox" name="types[]" value="{{ $value }}" class="h-4 w-4 rounded border-slate-300 text-brand-600" @checked(in_array($value, $checkedTypes, true))>
                        {{ $label }}
                    </label>
                @endforeach
            </div>
        </x-card>

        <x-card>
            <div class="grid gap-4 md:grid-cols-2">
                <div>
                    <label for="address" class="block text-sm font-medium text-slate-700">{{ __('counterparties.fields.address') }}</label>
                    <textarea id="address" name="address" rows="3" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 sm:text-sm">{{ old('address', $counterparty?->address) }}</textarea>
                </div>
                <div>
                    <label for="notes" class="block text-sm font-medium text-slate-700">{{ __('counterparties.fields.notes') }}</label>
                    <textarea id="notes" name="notes" rows="3" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 sm:text-sm">{{ old('notes', $counterparty?->notes) }}</textarea>
                </div>
            </div>
        </x-card>

        <div class="flex flex-col gap-2 sm:flex-row">
            <x-button>{{ __('ui.save') }}</x-button>
            <x-button variant="secondary" :href="$counterparty ? route('counterparties.show', $counterparty) : route('counterparties.index')">{{ __('ui.cancel') }}</x-button>
        </div>
    </form>
</x-layouts.app>
