<x-layouts.app :title="$driver ? __('logistics.drivers.edit') : __('logistics.drivers.new')">
    <form method="POST" action="{{ $driver ? route('logistics.drivers.update', $driver) : route('logistics.drivers.store') }}" class="space-y-6" autocomplete="off">
        @csrf
        @if ($driver) @method('PUT') @endif
        <x-card :description="__('logistics.drivers.subtitle')">
            <div class="grid gap-4 md:grid-cols-2">
                <x-input name="full_name" :label="__('logistics.fields.full_name')" :value="$driver?->full_name" required />
                <x-select name="carrier" :label="__('logistics.fields.carrier')" :options="$carriers" :selected="$driver?->carrier?->ulid" :placeholder="__('logistics.assets.own_fleet')" />
                <x-input name="phone" type="tel" :label="__('logistics.fields.phone')" :value="$driver?->phone" optional />
                <x-input name="license_number" :label="__('logistics.fields.license_number')" :value="$driver?->license_number" optional />
                <x-input name="national_id" inputmode="numeric" :label="__('logistics.fields.national_id')" :hint="__('logistics.drivers.national_id_hint')" :placeholder="$driver?->national_id_last4 ? '…'.$driver->national_id_last4 : null" optional />
            </div>
        </x-card>
        <div class="flex flex-col gap-2 sm:flex-row">
            <x-button>{{ __('ui.save') }}</x-button>
            <x-button variant="secondary" :href="route('logistics.drivers.index')">{{ __('ui.cancel') }}</x-button>
        </div>
    </form>
</x-layouts.app>
