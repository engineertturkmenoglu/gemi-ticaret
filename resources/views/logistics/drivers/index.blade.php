<x-layouts.app :title="__('logistics.drivers.title')">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <div class="space-y-3">
            @include('logistics.tabs', ['active' => 'drivers'])
            <p class="max-w-2xl text-sm text-slate-600">{{ __('logistics.drivers.subtitle') }}</p>
        </div>
        @can('create', App\Models\Driver::class)
            <x-button :href="route('logistics.drivers.create')" class="w-full sm:w-auto">{{ __('logistics.drivers.new') }}</x-button>
        @endcan
    </div>

    <form method="GET" action="{{ route('logistics.drivers.index') }}" class="grid gap-2 sm:grid-cols-[1fr_auto] sm:items-end">
        <x-input name="q" type="search" :label="__('logistics.drivers.search')" :value="$filters['q'] ?? null" />
        <x-button variant="secondary">{{ __('ui.filter') }}</x-button>
    </form>

    @if ($drivers->isEmpty())
        <x-card><p class="text-sm text-slate-500">{{ __('logistics.drivers.empty') }}</p></x-card>
    @else
        <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white shadow-sm">
            @foreach ($drivers as $driver)
                <li class="flex flex-col gap-2 p-4 sm:flex-row sm:items-center sm:justify-between">
                    <div class="min-w-0">
                        <p class="font-medium {{ $driver->isAnonymized() ? 'italic text-slate-400' : 'text-slate-900' }}">{{ $driver->displayName() }}</p>
                        @unless ($driver->isAnonymized())
                            <p class="text-sm text-slate-500">
                                {{ $driver->carrier?->name ?? __('logistics.assets.own_fleet') }}
                                @if ($driver->national_id_last4) · {{ __('logistics.drivers.id_ending', ['digits' => $driver->national_id_last4]) }} @endif
                                @if ($driver->phone) · {{ $driver->phone }} @endif
                            </p>
                        @endunless
                    </div>
                    @can('update', $driver)
                        <div class="flex gap-2">
                            <x-button variant="secondary" :href="route('logistics.drivers.edit', $driver)">{{ __('logistics.drivers.edit') }}</x-button>
                            <form method="POST" action="{{ route('logistics.drivers.anonymize', $driver) }}" onsubmit="return confirm(@js(__('logistics.drivers.anonymize_confirm')))">
                                @csrf
                                <x-button variant="danger">{{ __('logistics.drivers.anonymize') }}</x-button>
                            </form>
                        </div>
                    @endcan
                </li>
            @endforeach
        </ul>
        {{ $drivers->links() }}
    @endif
</x-layouts.app>
