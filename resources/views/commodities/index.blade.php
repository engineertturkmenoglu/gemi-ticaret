<x-layouts.app :title="__('cargo.title')">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <p class="max-w-3xl text-sm text-slate-600">{{ __('cargo.subtitle') }}</p>
        @can('create', App\Models\Commodity::class)
            <x-button :href="route('commodities.create')" class="w-full sm:w-auto">{{ __('cargo.new') }}</x-button>
        @endcan
    </div>

    <form method="GET" action="{{ route('commodities.index') }}" class="grid gap-2 sm:grid-cols-[1fr_14rem_auto] sm:items-end">
        <x-input name="q" type="search" :label="__('cargo.search')" :value="$filters['q'] ?? null" />
        <x-select name="cargo_type" :label="__('cargo.fields.cargo_type')" :options="$typeOptions" :selected="$filters['cargo_type'] ?? null" :placeholder="__('cargo.all_types')" />
        <x-button variant="secondary">{{ __('ui.filter') }}</x-button>
    </form>

    @if ($commodities->isEmpty())
        <x-card><p class="text-sm text-slate-500">{{ __('cargo.empty') }}</p></x-card>
    @else
        <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white shadow-sm">
            @foreach ($commodities as $commodity)
                <li>
                    <a href="{{ route('commodities.show', $commodity) }}" class="flex flex-col gap-1 p-4 hover:bg-slate-50 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="truncate font-medium text-slate-900">{{ $commodity->name }}</p>
                            <p class="text-sm text-slate-500">
                                {{ $commodity->cargo_type->label() }} · {{ $commodity->primary_measure->label() }}
                                · {{ trans_choice('cargo.profiles_count', $commodity->tolerance_profiles_count, ['count' => $commodity->tolerance_profiles_count]) }}
                            </p>
                        </div>
                        <span @class([
                            'self-start rounded-full px-2 py-0.5 text-xs sm:self-center',
                            'bg-slate-100 text-slate-700' => $commodity->isGlobal(),
                            'bg-brand-50 text-brand-700' => ! $commodity->isGlobal(),
                        ])>{{ $commodity->isGlobal() ? __('cargo.template') : __('cargo.company_defined') }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        {{ $commodities->links() }}
    @endif
</x-layouts.app>
