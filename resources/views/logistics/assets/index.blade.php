@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
<x-layouts.app :title="__('logistics.assets.title')">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <div class="space-y-3">
            @include('logistics.tabs', ['active' => 'assets'])
            <p class="max-w-2xl text-sm text-slate-600">{{ __('logistics.assets.subtitle') }}</p>
        </div>
        @can('create', App\Models\TransportAsset::class)
            <x-button :href="route('logistics.assets.create')" class="w-full sm:w-auto">{{ __('logistics.assets.new') }}</x-button>
        @endcan
    </div>

    <form method="GET" action="{{ route('logistics.assets.index') }}" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-[1fr_12rem_14rem_auto] lg:items-end">
        <x-input name="q" type="search" :label="__('logistics.assets.search')" :value="$filters['q'] ?? null" />
        <x-select name="kind" :label="__('logistics.fields.kind')" :options="$kinds" :selected="$filters['kind'] ?? null" :placeholder="__('logistics.assets.all_kinds')" />
        <x-select name="carrier" :label="__('logistics.fields.carrier')" :options="$carriers" :selected="$filters['carrier'] ?? null" :placeholder="__('logistics.assets.all_carriers')" />
        <x-button variant="secondary">{{ __('ui.filter') }}</x-button>
    </form>

    @if ($assets->isEmpty())
        <x-card><p class="text-sm text-slate-500">{{ __('logistics.assets.empty') }}</p></x-card>
    @else
        <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white shadow-sm">
            @foreach ($assets as $asset)
                <li class="flex flex-col gap-1 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="font-mono font-semibold text-slate-900">{{ $asset->display_identifier }}</p>
                        <p class="text-sm text-slate-500">
                            {{ $asset->kind->label() }} · {{ $asset->carrier?->name ?? __('logistics.assets.own_fleet') }}
                            @if ($asset->capacity_kg !== null) · {{ $quantities->format(App\Domain\Measurement\ValueObjects\Quantity::fromStorage($asset->capacity_kg, App\Domain\Measurement\Enums\Dimension::Mass), scale: 1) }} @endif
                        </p>
                    </div>
                    @can('update', $asset)
                        <x-button variant="secondary" :href="route('logistics.assets.edit', $asset)">{{ __('logistics.assets.edit') }}</x-button>
                    @endcan
                </li>
            @endforeach
        </ul>
        {{ $assets->links() }}
    @endif
</x-layouts.app>
