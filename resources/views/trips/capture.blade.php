<x-layouts.app :title="__('trips.capture_title').' · '.$operation->reference">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('operations.show', $operation) }}" class="text-sm text-brand-600 hover:underline">← {{ $operation->reference }}</a>
        <span class="flex gap-4">
            <a href="{{ route('operations.trips.offline', $operation) }}" class="text-sm text-brand-600 hover:underline">{{ __('trips.offline.open') }}</a>
            <a href="{{ route('operations.trips.index', $operation) }}" class="text-sm text-brand-600 hover:underline">{{ __('trips.open_trips') }} →</a>
        </span>
    </div>

    <x-card :title="__('trips.load.title')" :description="count($vessels) === 1 ? __('trips.load.help_vessel', ['port' => $operation->dischargePort->name, 'vessel' => reset($vessels)]) : __('trips.load.help', ['port' => $operation->dischargePort->name])">
        <form method="POST" action="{{ route('operations.trips.store', $operation) }}" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <div class="grid gap-3 sm:grid-cols-2">
                @if (count($vessels) > 1)
                    <x-select id="load-vessel" name="vessel" :label="__('trips.fields.vessel')" :options="$vessels" :placeholder="''" :hint="__('trips.hints.vessel')" required />
                @elseif (count($vessels) === 1)
                    <input type="hidden" name="vessel" value="{{ array_key_first($vessels) }}">
                @endif
                <x-input id="load-vehicle" name="vehicle" :label="__('trips.fields.vehicle')" list="known-plates" autocapitalize="characters" autocomplete="off" required />
                <x-input id="load-trailer" name="trailer" :label="__('trips.fields.trailer')" autocapitalize="characters" optional />
                <x-select id="load-carrier" name="carrier" :label="__('trips.fields.carrier')" :options="$carriers" :placeholder="__('ui.none')" />
                <x-select id="load-driver" name="driver" :label="__('trips.fields.driver')" :options="$drivers" :placeholder="__('ui.none')" />
            </div>
            <datalist id="known-plates">
                @foreach ($plates as $plate)<option value="{{ $plate }}"></option>@endforeach
            </datalist>
            @include('trips.partials.weights', ['prefix' => 'load'])
            <div class="grid gap-3 sm:grid-cols-2">
                <x-input id="load-waybill" name="waybill_number" :label="__('trips.fields.waybill_number')" optional />
                <x-input id="load-seals" name="seals" :label="__('trips.fields.seals')" :hint="__('trips.hints.seals')" optional />
            </div>
            <x-button class="w-full sm:w-auto">{{ __('trips.load.submit') }}</x-button>
        </form>
    </x-card>

    <x-card :title="__('trips.arrival.title')" :description="__('trips.arrival.help')">
        <form method="GET" action="{{ route('operations.trips.capture', $operation) }}" class="mb-4 flex gap-2">
            <div class="flex-1"><x-input id="find-vehicle" name="vehicle" :label="__('trips.fields.vehicle')" :value="$search" autocapitalize="characters" /></div>
            <x-button variant="secondary" class="self-end">{{ __('trips.arrival.find') }}</x-button>
        </form>

        @if ($inTransit->isEmpty())
            <p class="text-sm text-slate-500">{{ __('trips.arrival.none') }}</p>
        @else
            <ul class="space-y-2">
                @foreach ($inTransit as $leg)
                    @php($out = $leg->measurements->first())
                    <li x-data="{ open: false }" class="rounded-lg border border-slate-200">
                        <button type="button" class="flex min-h-11 w-full items-center justify-between gap-2 px-3 py-2 text-left" @click="open = !open" :aria-expanded="open.toString()">
                            <span><span class="font-mono font-semibold">{{ $leg->vehicle_display }}</span> <span class="text-sm text-slate-500">#{{ $leg->sequence }}</span></span>
                            <span class="text-xs text-slate-500">{{ __('trips.departed', ['time' => $leg->departed_at?->setTimezone($operation->dischargePort->zone())->format('d.m H:i')]) }}</span>
                        </button>
                        <form x-cloak x-show="open" method="POST" action="{{ route('trips.arrival', $leg) }}" enctype="multipart/form-data" class="space-y-3 border-t border-slate-100 p-3">
                            @csrf
                            @include('trips.partials.weights', ['prefix' => 'arrival-'.$leg->ulid])
                            <x-button class="w-full sm:w-auto">{{ __('trips.arrival.submit') }}</x-button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
</x-layouts.app>
