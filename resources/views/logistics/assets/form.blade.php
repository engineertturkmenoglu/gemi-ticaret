<x-layouts.app :title="$asset ? __('logistics.assets.edit') : __('logistics.assets.new')">
    <form method="POST" action="{{ $asset ? route('logistics.assets.update', $asset) : route('logistics.assets.store') }}" class="space-y-6">
        @csrf
        @if ($asset) @method('PUT') @endif
        <x-card>
            <div class="grid gap-4 md:grid-cols-2">
                <x-select name="kind" :label="__('logistics.fields.kind')" :options="$kinds" :selected="$asset?->kind->value ?? 'truck'" />
                <x-input name="identifier" :label="__('logistics.fields.identifier')" :value="$asset?->display_identifier" autocapitalize="characters" required />
                <x-select name="carrier" :label="__('logistics.fields.carrier')" :options="$carriers" :selected="$asset?->carrier?->ulid" :placeholder="__('logistics.assets.own_fleet')" />
                <x-select name="unit" :label="__('logistics.fields.unit')" :options="$units" :selected="$unit" />
                <x-input name="capacity" inputmode="decimal" :label="__('logistics.fields.capacity')" :value="$capacity" optional />
                <x-input name="tare" inputmode="decimal" :label="__('logistics.fields.tare')" :value="$tare" optional />
            </div>
            <div class="mt-4">
                <label for="notes" class="block text-sm font-medium text-slate-700">{{ __('logistics.fields.notes') }}</label>
                <textarea id="notes" name="notes" rows="2" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 sm:text-sm">{{ old('notes', $asset?->notes) }}</textarea>
            </div>
        </x-card>
        <div class="flex flex-col gap-2 sm:flex-row">
            <x-button>{{ __('ui.save') }}</x-button>
            <x-button variant="secondary" :href="route('logistics.assets.index')">{{ __('ui.cancel') }}</x-button>
        </div>
    </form>
</x-layouts.app>
