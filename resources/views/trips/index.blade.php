@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
@php
    $port = App\Domain\Reconciliation\Enums\MeasurementPoint::WeighbridgePort;
    $dest = App\Domain\Reconciliation\Enums\MeasurementPoint::WeighbridgeDestination;
    $difference = $summary['destination_net_delivered']->minus($summary['port_net_delivered']);
    $pct = $summary['port_net_delivered']->isZero() ? null : $difference->base->multipliedBy(100)->dividedBy($summary['port_net_delivered']->base, 2, Brick\Math\RoundingMode::HalfUp);
@endphp
<x-layouts.app :title="__('trips.title').' · '.$operation->reference">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <x-operation-nav :operation="$operation" current="trips" />
            <p class="mt-1 text-sm text-slate-600">{{ __('trips.subtitle') }}</p>
        </div>
        @can('capture', [App\Models\TransportLeg::class, $operation])
            <div class="flex flex-wrap gap-2">
                @can('create', [App\Models\ImportBatch::class, $operation])
                    <x-button variant="secondary" :href="route('operations.trips.imports.create', $operation)">{{ __('imports.open') }}</x-button>
                @endcan
                <x-button variant="secondary" :href="route('operations.trips.export', [$operation, ...request()->query()])">{{ __('ui.export_csv') }}</x-button>
                <x-button variant="secondary" :href="route('operations.trips.offline', $operation)">{{ __('trips.offline.open') }}</x-button>
                <x-button :href="route('operations.trips.capture', $operation)">{{ __('trips.open_capture') }}</x-button>
            </div>
        @endcan
    </div>

    <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-white p-4"><dt class="text-xs text-slate-500">{{ __('trips.summary.legs') }}</dt><dd class="mt-1 text-xl font-semibold">{{ $summary['legs'] }}</dd><dd class="text-xs text-slate-500">{{ __('trips.summary.in_transit') }}: {{ $summary['in_transit'] }} · {{ __('trips.summary.delivered') }}: {{ $summary['delivered'] }}</dd></div>
        <div class="rounded-xl border border-slate-200 bg-white p-4"><dt class="text-xs text-slate-500">{{ __('trips.summary.port_net') }}</dt><dd class="mt-1 text-xl font-semibold">{{ $quantities->format($summary['port_net'], scale: 3) }}</dd></div>
        <div class="rounded-xl border border-slate-200 bg-white p-4"><dt class="text-xs text-slate-500">{{ __('trips.summary.destination_net') }}</dt><dd class="mt-1 text-xl font-semibold">{{ $quantities->format($summary['destination_net_delivered'], scale: 3) }}</dd></div>
        <div @class(['rounded-xl border bg-white p-4', 'border-amber-300' => $difference->base->isNegative(), 'border-slate-200' => ! $difference->base->isNegative()])>
            <dt class="text-xs text-slate-500">{{ __('trips.summary.difference') }}</dt>
            <dd class="mt-1 text-xl font-semibold {{ $difference->base->isNegative() ? 'text-amber-700' : '' }}">{{ $quantities->format($difference, scale: 3) }}</dd>
            @if ($pct !== null)<dd class="text-xs text-slate-500">{{ $pct }} %</dd>@endif
        </div>
    </dl>

    <form method="GET" action="{{ route('operations.trips.index', $operation) }}" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-[1fr_12rem_12rem_auto] lg:items-end">
        <x-input name="q" type="search" :label="__('trips.search')" :value="$filters['q'] ?? null" />
        <x-select name="status" :label="__('operations.fields.status')" :options="collect(App\Domain\Logistics\Enums\LegStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :selected="$filters['status'] ?? null" :placeholder="__('trips.all_statuses')" />
        @if (count($vessels) > 1)
            <x-select name="vessel" :label="__('trips.fields.vessel')" :options="$vessels" :selected="$filters['vessel'] ?? null" :placeholder="__('trips.all_vessels')" />
        @endif
        <x-button variant="secondary">{{ __('ui.filter') }}</x-button>
    </form>

    @if ($chain->hasSeveralVessels() || $chain->hasUnassigned())
        @include('operations.partials.vessels', ['chain' => $chain, 'vesselOptions' => [], 'positions' => [], 'fleet' => []])
    @endif

    @error('photo')
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
    @enderror

    @if ($legs->isEmpty())
        <x-card><p class="text-sm text-slate-500">{{ __('trips.empty') }}</p></x-card>
    @else
        <ul class="space-y-2">
            @foreach ($legs as $leg)
                @php
                    $out = $leg->measurementAt($port);
                    $in = $leg->measurementAt($dest);
                    $variance = $leg->variance($port, $dest);
                @endphp
                <li class="rounded-xl border border-slate-200 bg-white p-3 shadow-sm" x-data="{ panel: null }">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <p><span class="font-mono font-semibold text-slate-900">{{ $leg->vehicle_display }}</span> <span class="text-sm text-slate-500">#{{ $leg->sequence }}</span>
                            @if ($leg->asset_id === null)<span class="ml-1 rounded bg-amber-50 px-1.5 text-xs text-amber-800">{{ __('trips.unmatched_vehicle') }}</span>@endif
                        </p>
                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ $leg->status->label() }}</span>
                    </div>
                    @if ($leg->operationVessel)<p class="text-xs text-slate-600" data-leg-vessel="{{ $leg->operationVessel->vessel->ulid }}">{{ $leg->operationVessel->vessel->name }}</p>@endif
                    <p class="text-xs text-slate-500">{{ $leg->carrier?->name }} @if ($leg->driver) · {{ $leg->driver->displayName() }} @endif @if ($leg->seal_numbers) · {{ __('trips.seals', ['seals' => implode(', ', $leg->seal_numbers)]) }} @endif</p>
                    <dl class="mt-2 grid grid-cols-3 gap-2 text-sm">
                        <div><dt class="text-xs text-slate-500">{{ __('trips.port') }}</dt><dd class="font-medium">{{ $out ? $quantities->format($out->quantity(), scale: 3) : '—' }}</dd>@if ($out)<dd class="text-xs text-slate-500">{{ $out->measured_at->setTimezone($zone)->format('d.m H:i') }}</dd>@endif</div>
                        <div><dt class="text-xs text-slate-500">{{ __('trips.destination') }}</dt><dd class="font-medium">{{ $in ? $quantities->format($in->quantity(), scale: 3) : '—' }}</dd>@if ($in)<dd class="text-xs text-slate-500">{{ $in->measured_at->setTimezone($zone)->format('d.m H:i') }}</dd>@endif</div>
                        <div><dt class="text-xs text-slate-500">{{ __('trips.difference') }}</dt><dd @class(['font-medium', 'text-amber-700' => $variance?->base->isNegative()])>{{ $variance ? $quantities->format($variance, App\Domain\Measurement\Enums\UnitOfMeasure::Kilogram, 0) : '—' }}</dd></div>
                    </dl>
                    @foreach (array_filter([$out, $in]) as $m)
                        @include('trips.partials.photo-evidence', ['measurement' => $m, 'leg' => $leg])
                    @endforeach
                    @foreach ($leg->measurements->whereNotNull('superseded_at') as $old)
                        <p class="mt-1 text-xs text-slate-400 line-through">{{ $old->point->value === 'weighbridge_port' ? __('trips.port') : __('trips.destination') }} {{ $quantities->format($old->quantity(), scale: 3) }}</p>
                        <p class="text-xs text-slate-500">{{ __('trips.superseded', ['reason' => $old->supersede_reason]) }}</p>
                    @endforeach

                    @can('manage', $leg)
                        <div class="mt-2 flex flex-wrap gap-2">
                            @foreach (array_filter([$out, $in]) as $m)
                                <x-button type="button" variant="secondary" @click="panel = panel === '{{ $m->ulid }}' ? null : '{{ $m->ulid }}'">{{ __('trips.correct') }} ({{ $m->point->value === 'weighbridge_port' ? __('trips.port') : __('trips.destination') }})</x-button>
                            @endforeach
                            @if ($leg->status->value === 'in_transit')
                                <x-button type="button" variant="secondary" @click="panel = panel === 'cancel' ? null : 'cancel'">{{ __('trips.cancel') }}</x-button>
                            @endif
                        </div>
                        @foreach (array_filter([$out, $in]) as $m)
                            <form x-cloak x-show="panel === '{{ $m->ulid }}'" method="POST" action="{{ route('measurements.supersede', $m) }}" class="mt-2 grid gap-2 border-t border-slate-100 pt-2 sm:grid-cols-5 sm:items-end">
                                @csrf
                                <x-input :id="'c-g-'.$m->ulid" name="gross" inputmode="decimal" :label="__('trips.fields.gross').' ('.$unit->symbol().')'" />
                                <x-input :id="'c-t-'.$m->ulid" name="tare" inputmode="decimal" :label="__('trips.fields.tare').' ('.$unit->symbol().')'" />
                                <x-input :id="'c-n-'.$m->ulid" name="net" inputmode="decimal" :label="__('trips.fields.net').' ('.$unit->symbol().')'" />
                                <input type="hidden" name="unit" value="{{ $unit->value }}">
                                <x-input :id="'c-r-'.$m->ulid" name="reason" :label="__('trips.fields.reason')" required minlength="5" />
                                <x-button>{{ __('ui.save') }}</x-button>
                            </form>
                        @endforeach
                        <form x-cloak x-show="panel === 'cancel'" method="POST" action="{{ route('trips.cancel', $leg) }}" class="mt-2 flex flex-col gap-2 border-t border-slate-100 pt-2 sm:flex-row sm:items-end">
                            @csrf
                            <div class="flex-1"><x-input :id="'cancel-'.$leg->ulid" name="reason" :label="__('trips.fields.reason')" required minlength="5" /></div>
                            <x-button variant="danger">{{ __('trips.cancel') }}</x-button>
                        </form>
                    @endcan
                </li>
            @endforeach
        </ul>
        {{ $legs->links() }}
    @endif
</x-layouts.app>
