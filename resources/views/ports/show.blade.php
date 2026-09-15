<x-layouts.app :title="$port->label()">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <span @class([
            'self-start rounded-full px-2 py-0.5 text-xs',
            'bg-slate-100 text-slate-700' => $port->isGlobal(),
            'bg-brand-50 text-brand-700' => ! $port->isGlobal(),
        ])>{{ $port->isGlobal() ? __('ports.reference') : __('ports.company_defined') }}</span>
        @can('update', $port)
            <x-button variant="secondary" :href="route('ports.edit', $port)">{{ __('ports.edit') }}</x-button>
        @endcan
    </div>

    @if ($port->isGlobal())
        <p class="text-sm text-slate-500">{{ __('ports.reference_notice') }}</p>
    @endif

    <x-card>
        <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div><dt class="text-slate-500">{{ __('ports.fields.country_code') }}</dt><dd class="font-medium text-slate-800">{{ $countryName }}</dd></div>
            <div><dt class="text-slate-500">{{ __('ports.fields.timezone') }}</dt><dd class="font-medium text-slate-800">{{ $port->timezone }}</dd></div>
            <div><dt class="text-slate-500">{{ __('ports.local_time') }}</dt><dd class="font-medium text-slate-800"><x-datetime :value="$localTime" :zone="$port->zone()" /></dd></div>
            @if ($port->latitude !== null)
                <div><dt class="text-slate-500">{{ __('ports.fields.latitude') }} / {{ __('ports.fields.longitude') }}</dt><dd class="font-mono text-slate-800">{{ $port->latitude }}, {{ $port->longitude }}</dd></div>
            @endif
        </dl>
    </x-card>
</x-layouts.app>
