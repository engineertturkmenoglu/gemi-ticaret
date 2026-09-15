@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
<x-layouts.app :title="__('vessels.title')">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <p class="max-w-2xl text-sm text-slate-600">{{ __('vessels.subtitle') }}</p>
        @can('create', App\Models\Vessel::class)
            <x-button :href="route('vessels.create')" class="w-full sm:w-auto">{{ __('vessels.new') }}</x-button>
        @endcan
    </div>

    <form method="GET" action="{{ route('vessels.index') }}" class="grid gap-2 sm:grid-cols-[1fr_14rem_auto] sm:items-end">
        <x-input name="q" type="search" :label="__('vessels.search')" :value="$filters['q'] ?? null" />
        <x-select name="type" :label="__('vessels.fields.vessel_type')" :options="$typeOptions" :selected="$filters['type'] ?? null" :placeholder="__('vessels.all_types')" />
        <x-button variant="secondary">{{ __('ui.filter') }}</x-button>
    </form>

    @if ($vessels->isEmpty())
        <x-card><p class="text-sm text-slate-500">{{ __('vessels.empty') }}</p></x-card>
    @else
        <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white shadow-sm">
            @foreach ($vessels as $vessel)
                <li>
                    <a href="{{ route('vessels.show', $vessel) }}" class="flex flex-col gap-1 p-4 hover:bg-slate-50 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="truncate font-medium text-slate-900">{{ $vessel->name }}</p>
                            <p class="text-sm text-slate-500">
                                {{ $vessel->vessel_type->label() }}
                                @if ($vessel->imo_number) · IMO {{ $vessel->imo_number }} @endif
                                @if ($vessel->flag_country_code) · {{ $vessel->flag_country_code }} @endif
                            </p>
                        </div>
                        @if ($vessel->deadweight())
                            <span class="text-sm text-slate-600">{{ $quantities->format($vessel->deadweight(), scale: 0) }} DWT</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
        {{ $vessels->links() }}
    @endif
</x-layouts.app>
