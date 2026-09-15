<x-layouts.app :title="__('ports.title')">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <p class="max-w-3xl text-sm text-slate-600">{{ __('ports.subtitle') }}</p>
        @can('create', App\Models\Port::class)
            <x-button :href="route('ports.create')" class="w-full sm:w-auto">{{ __('ports.new') }}</x-button>
        @endcan
    </div>

    <form method="GET" action="{{ route('ports.index') }}" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-[1fr_14rem_12rem_auto] lg:items-end">
        <x-input name="q" type="search" :label="__('ports.search')" :value="$filters['q'] ?? null" />
        <x-select name="country" :label="__('ports.fields.country_code')" :options="$countries" :selected="$filters['country'] ?? null" :placeholder="__('ports.all_countries')" />
        <x-select name="scope" :label="__('ports.title')" :options="['global' => __('ports.scope_global'), 'company' => __('ports.scope_company')]" :selected="$filters['scope'] ?? null" :placeholder="__('ports.all_scopes')" />
        <x-button variant="secondary">{{ __('ui.filter') }}</x-button>
    </form>

    @if ($ports->isEmpty())
        <x-card><p class="text-sm text-slate-500">{{ __('ports.empty') }}</p></x-card>
    @else
        <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white shadow-sm">
            @foreach ($ports as $port)
                <li>
                    <a href="{{ route('ports.show', $port) }}" class="flex flex-col gap-1 p-4 hover:bg-slate-50 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="truncate font-medium text-slate-900">{{ $port->name }} @if ($port->unlocode)<span class="font-mono text-sm text-slate-500">{{ $port->unlocode }}</span>@endif</p>
                            <p class="text-sm text-slate-500">{{ $countries[$port->country_code] ?? $port->country_code }} · {{ $port->timezone }}</p>
                        </div>
                        <span @class([
                            'self-start rounded-full px-2 py-0.5 text-xs sm:self-center',
                            'bg-slate-100 text-slate-700' => $port->isGlobal(),
                            'bg-brand-50 text-brand-700' => ! $port->isGlobal(),
                        ])>{{ $port->isGlobal() ? __('ports.reference') : __('ports.company_defined') }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        {{ $ports->links() }}
    @endif
</x-layouts.app>
