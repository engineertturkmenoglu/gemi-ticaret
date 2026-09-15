<x-layouts.app :title="$port ? __('ports.edit') : __('ports.new')">
    <form method="POST" action="{{ $port ? route('ports.update', $port) : route('ports.store') }}" class="space-y-6">
        @csrf
        @if ($port) @method('PUT') @endif
        <x-card>
            <div class="grid gap-4 md:grid-cols-2">
                <x-input name="name" :label="__('ports.fields.name')" :value="$port?->name" required />
                <x-input name="unlocode" :label="__('ports.fields.unlocode')" :value="$port?->unlocode" :hint="__('ports.hints.unlocode')" maxlength="6" optional />
                <x-select name="country_code" :label="__('ports.fields.country_code')" :options="$countries" :selected="$port?->country_code" :placeholder="''" required />
                <x-select name="timezone" :label="__('ports.fields.timezone')" :options="$timezones" :selected="$port?->timezone" :placeholder="''" :hint="__('ports.hints.timezone')" required />
                <x-input name="latitude" inputmode="decimal" :label="__('ports.fields.latitude')" :value="$port?->latitude" optional />
                <x-input name="longitude" inputmode="decimal" :label="__('ports.fields.longitude')" :value="$port?->longitude" optional />
            </div>
        </x-card>
        <div class="flex flex-col gap-2 sm:flex-row">
            <x-button>{{ __('ui.save') }}</x-button>
            <x-button variant="secondary" :href="$port ? route('ports.show', $port) : route('ports.index')">{{ __('ui.cancel') }}</x-button>
        </div>
    </form>
</x-layouts.app>
