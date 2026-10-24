{{-- The vessels of an operation and each one's chain: ship → truck → destination, with both differences. --}}
@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
<x-card :title="__('operations.vessels.title')" :description="__('operations.vessels.help')">
    @error('vessel')<div role="alert" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror

    @if ($chain->isEmpty())
        <p class="text-sm text-slate-500" data-chain-empty>{{ __('operations.vessels.none') }}</p>
    @else
        <ul class="divide-y divide-slate-100">
            @foreach ($chain->links as $link)
                <li class="py-3" data-chain-row="{{ $link->parcelUlid ?? 'unassigned' }}">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <p class="font-semibold text-slate-900">
                            <span class="text-xs font-normal text-slate-400">{{ $link->sequence }}.</span>
                            @if ($link->vesselUlid)
                                @can('viewAny', App\Models\Vessel::class)
                                    <a class="text-brand-700 hover:underline" href="{{ route('vessels.show', $link->vesselUlid) }}">{{ $link->vesselName }}</a>
                                @else
                                    {{ $link->vesselName }}
                                @endcan
                            @else
                                <span class="text-amber-800">{{ __('operations.vessels.unassigned') }}</span>
                            @endif
                        </p>
                        <p class="text-xs text-slate-500">
                            {{ __('operations.vessels.trips', ['count' => $link->legs]) }}
                            @if ($link->inTransit > 0) · {{ __('trips.summary.in_transit') }}: {{ $link->inTransit }}@endif
                            @php
                                $position = $link->vesselUlid ? ($positions[$link->vesselUlid] ?? null) : null;
                            @endphp
                            @if ($position)
                                · <span data-vessel-position="{{ $link->vesselUlid }}">{{ $position->coordinates() }}</span>
                                <span @class(['ml-1 rounded-full px-1.5', 'bg-amber-100 text-amber-900' => $position->isStale(), 'bg-slate-100 text-slate-600' => ! $position->isStale()])>{{ __('integrations.position.age', ['age' => $position->ageMinutes()]) }}</span>
                            @endif
                        </p>
                    </div>

                    <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-2 text-sm lg:grid-cols-5">
                        <div>
                            <dt class="text-xs text-slate-500">{{ $link->referenceKind?->label() ?? __('operations.vessels.reference') }}</dt>
                            <dd class="font-medium text-slate-800" data-chain-reference>{{ $link->reference ? $quantities->format($link->reference, scale: 3) : '—' }}</dd>
                            @if ($link->reference)<dd class="text-xs text-slate-500">{{ $link->referenceConfidence->label() }}</dd>@endif
                        </div>
                        @if (($logistics ?? null) === App\Domain\Operation\Enums\LogisticsModel::Buyer)
                            {{-- The buyer collects at the port: there is no truck chain of ours to show for this ship. --}}
                            <div class="col-span-1 lg:col-span-4" data-chain-buyer-logistics>
                                <dt class="text-xs text-slate-500">{{ __('operations.logistics.title') }}</dt>
                                <dd class="text-sm text-slate-700">{{ $logistics->description() }}</dd>
                            </div>
                        @else
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('trips.summary.port_net') }}</dt>
                            <dd class="font-medium text-slate-800" data-chain-port>{{ $quantities->format($link->portNet, scale: 3) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">{{ $chain->final ? __('operations.vessels.ship_to_truck') : __('operations.vessels.ashore') }}</dt>
                            @if ($chain->final)
                                <dd @class(['font-medium', 'text-amber-700' => $link->shipToTruck()?->base->isNegative(), 'text-slate-800' => ! $link->shipToTruck()?->base->isNegative()]) data-chain-ship-truck>
                                    {{ $link->shipToTruck() ? $quantities->format($link->shipToTruck(), scale: 3) : '—' }}
                                </dd>
                                @if ($link->shipToTruckPct() !== null)<dd class="text-xs text-slate-500">{{ $link->shipToTruckPct() }} %</dd>@endif
                            @else
                                {{-- Still discharging: what is ashore is progress, not a shortfall. --}}
                                <dd class="font-medium text-slate-800" data-chain-ship-truck>{{ $link->dischargedPct() !== null ? $link->dischargedPct().' %' : '—' }}</dd>
                                <dd class="text-xs text-slate-500">{{ __('operations.vessels.still_discharging') }}</dd>
                            @endif
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('trips.summary.destination_net') }}</dt>
                            <dd class="font-medium text-slate-800" data-chain-destination>{{ $quantities->format($link->destinationNetDelivered, scale: 3) }}</dd>
                        </div>
                        <div>
                            <dt class="text-xs text-slate-500">{{ __('operations.vessels.truck_to_site') }}</dt>
                            <dd @class(['font-medium', 'text-amber-700' => $link->truckToSite()->base->isNegative(), 'text-slate-800' => ! $link->truckToSite()->base->isNegative()]) data-chain-truck-site>
                                {{ $quantities->format($link->truckToSite(), scale: 3) }}
                            </dd>
                            @if ($link->truckToSitePct() !== null)<dd class="text-xs text-slate-500">{{ $link->truckToSitePct() }} %</dd>@endif
                        </div>
                        @endif
                    </dl>

                    @can('update', $operation)
                        @if ($link->parcelUlid && $link->legs === 0)
                            <form method="POST" action="{{ route('operations.vessels.destroy', [$operation, $link->parcelUlid]) }}" class="mt-2">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="min-h-11 text-xs text-red-700 hover:underline">{{ __('operations.vessels.detach') }}</button>
                            </form>
                        @endif
                    @endcan
                </li>
            @endforeach
        </ul>

        @if (($fleet ?? []) !== [])
            {{-- Where her ships are now. Reported by a provider, never a figure anything is based on. --}}
            <div
                class="mt-4 h-64 w-full overflow-hidden rounded-lg border border-slate-200"
                data-vessel-map
                data-fleet="{{ json_encode($fleet) }}"
                role="img"
                aria-label="{{ __('operations.vessels.map_alt') }}"
            ></div>
            <p class="mt-2 text-xs text-slate-500">{{ __('integrations.position.not_evidence') }}</p>
        @endif

        @if ($chain->hasSeveralVessels())
            <dl class="mt-3 grid grid-cols-2 gap-3 border-t border-slate-100 pt-3 text-sm lg:grid-cols-4">
                <div><dt class="text-xs text-slate-500">{{ __('operations.vessels.total_reference') }}</dt><dd class="font-semibold text-slate-900" data-chain-total-reference>{{ $chain->reference() ? $quantities->format($chain->reference(), scale: 3) : '—' }}</dd></div>
                <div><dt class="text-xs text-slate-500">{{ __('trips.summary.port_net') }}</dt><dd class="font-semibold text-slate-900" data-chain-total-port>{{ $quantities->format($chain->portNet(), scale: 3) }}</dd></div>
                <div><dt class="text-xs text-slate-500">{{ __('trips.summary.destination_net') }}</dt><dd class="font-semibold text-slate-900" data-chain-total-destination>{{ $quantities->format($chain->destinationNetDelivered(), scale: 3) }}</dd></div>
                <div><dt class="text-xs text-slate-500">{{ __('operations.vessels.truck_to_site') }}</dt><dd @class(['font-semibold', 'text-amber-700' => $chain->truckToSite()->base->isNegative(), 'text-slate-900' => ! $chain->truckToSite()->base->isNegative()]) data-chain-total-truck-site>{{ $quantities->format($chain->truckToSite(), scale: 3) }}</dd></div>
            </dl>
        @endif
    @endif

    @can('update', $operation)
        @if ($vesselOptions !== [])
            <form method="POST" action="{{ route('operations.vessels.store', $operation) }}" class="mt-4 grid gap-3 border-t border-slate-100 pt-4 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                @csrf
                <x-select id="attach-vessel" name="vessel" :label="__('operations.vessels.add')" :options="$vesselOptions" :placeholder="''" required />
                <x-input id="attach-notes" name="notes" :label="__('operations.vessels.notes')" optional />
                <x-button variant="secondary">{{ __('operations.vessels.attach') }}</x-button>
            </form>
        @endif
    @endcan
</x-card>
