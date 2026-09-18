<x-layouts.app :title="$vessel ? __('vessels.edit') : __('vessels.new')">
    <form method="POST" action="{{ $vessel ? route('vessels.update', $vessel) : route('vessels.store') }}" class="space-y-6">
        @csrf
        @if ($vessel) @method('PUT') @endif
        <x-card>
            <div class="grid gap-4 md:grid-cols-2">
                <x-input name="name" :label="__('vessels.fields.name')" :value="$vessel?->name" required />
                <x-select name="vessel_type" :label="__('vessels.fields.vessel_type')" :options="$typeOptions" :selected="$vessel?->vessel_type->value ?? 'bulk_carrier'" />
                <x-input name="imo_number" inputmode="numeric" :label="__('vessels.fields.imo_number')" :value="$vessel?->imo_number" maxlength="11" optional />
                <x-select name="flag_country_code" :label="__('vessels.fields.flag_country_code')" :options="$countries" :selected="$vessel?->flag_country_code" :placeholder="__('ui.none')" />
                <x-input name="mmsi" inputmode="numeric" :label="__('vessels.fields.mmsi')" :value="$vessel?->mmsi" maxlength="9" optional />
                <x-input name="call_sign" :label="__('vessels.fields.call_sign')" :value="$vessel?->call_sign" optional />
                <x-input name="year_built" type="number" inputmode="numeric" :label="__('vessels.fields.year_built')" :value="$vessel?->year_built" optional />
                <x-input name="gross_tonnage" type="number" inputmode="numeric" :label="__('vessels.fields.gross_tonnage')" :value="$vessel?->gross_tonnage" optional />
                <div class="grid grid-cols-[1fr_9rem] gap-2">
                    <x-input name="deadweight" inputmode="decimal" :label="__('vessels.fields.deadweight')" :value="$deadweightValue" optional />
                    <x-select name="deadweight_unit" :label="__('vessels.fields.deadweight_unit')" :options="$massUnits" :selected="$defaultUnit" />
                </div>
            </div>
            <div class="mt-4">
                <label for="notes" class="block text-sm font-medium text-slate-700">{{ __('vessels.fields.notes') }}</label>
                <textarea id="notes" name="notes" rows="3" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 sm:text-sm">{{ old('notes', $vessel?->notes) }}</textarea>
            </div>
        </x-card>
        <div class="flex flex-col gap-2 sm:flex-row">
            <x-button>{{ __('ui.save') }}</x-button>
            <x-button variant="secondary" :href="$vessel ? route('vessels.show', $vessel) : route('vessels.index')">{{ __('ui.cancel') }}</x-button>
        </div>
    </form>
</x-layouts.app>
