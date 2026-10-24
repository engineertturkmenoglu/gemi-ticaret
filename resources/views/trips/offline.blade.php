@php
    $field = 'mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 sm:text-sm';
    $label = 'block text-sm font-medium text-slate-700';
    $config = [
        'operation' => $operation->ulid,
        'timezone' => $operation->dischargePort->timezone,
        'bootstrapUrl' => route('capture-api.bootstrap', $operation),
        'loadUrl' => route('capture-api.loads', $operation),
        'arrivalUrl' => route('capture-api.arrivals', $operation),
        'messages' => [
            'queued' => __('trips.offline.queued'),
            'incomplete' => __('trips.offline.incomplete'),
            'onDevice' => __('trips.offline.on_device'),
            'loadBlocked' => __('trips.offline.load_failed'),
            'vesselRequired' => __('trips.errors.vessel_required'),
        ],
    ];
@endphp
<x-layouts.app :title="__('trips.offline.title').' · '.$operation->reference">
    <div x-data="offlineCapture(@js($config))" class="space-y-4" data-offline-capture data-no-select2>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <a href="{{ route('operations.trips.index', $operation) }}" class="text-sm text-brand-600 hover:underline">← {{ __('trips.open_trips') }}</a>
            <span class="text-xs text-slate-500">{{ $operation->reference }} · {{ $operation->dischargePort->name }}</span>
        </div>

        {{-- Connection and queue status --}}
        <div class="rounded-lg border p-3 text-sm" :class="online ? 'border-emerald-200 bg-emerald-50' : 'border-amber-200 bg-amber-50'" role="status" aria-live="polite">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <p class="font-medium">
                    <span x-show="online" data-status="online">{{ __('trips.offline.online') }}</span>
                    <span x-cloak x-show="!online" data-status="offline">{{ __('trips.offline.offline') }}</span>
                </p>
                <button type="button" class="min-h-11 rounded-lg border border-slate-300 bg-white px-3 text-sm font-medium disabled:opacity-50" @click="sync()" :disabled="syncing || !online">
                    <span x-show="!syncing">{{ __('trips.offline.sync_now') }}</span>
                    <span x-cloak x-show="syncing">{{ __('trips.offline.syncing') }}</span>
                </button>
            </div>
            <p class="mt-1 text-slate-600">
                <span data-count="pending" x-text="pending"></span> {{ __('trips.offline.pending') }} ·
                <span data-count="synced" x-text="synced"></span> {{ __('trips.offline.synced') }} ·
                <span data-count="failed" x-text="failed.length"></span> {{ __('trips.offline.failed') }}
            </p>
            <p x-cloak x-show="authProblem" class="mt-2 text-red-700">{{ __('trips.offline.auth_problem') }}</p>
            <p x-cloak x-show="!boot" class="mt-2 text-amber-800">{{ __('trips.offline.no_bootstrap') }}</p>
        </div>

        <p x-cloak x-show="notice" x-text="notice" class="rounded-lg bg-slate-100 p-3 text-sm" role="status"></p>

        <x-card :title="__('trips.load.title')" :description="__('trips.offline.load_help', ['port' => $operation->dischargePort->name, 'zone' => $operation->dischargePort->timezone])">
            <form class="space-y-3" @submit.prevent="queueLoad()">
                <div class="grid gap-3 sm:grid-cols-2">
                    <div x-cloak x-show="vessels.length > 1">
                        <label for="off-vessel" class="{{ $label }}">{{ __('trips.fields.vessel') }}</label>
                        <select id="off-vessel" x-model="load.vessel" class="{{ $field }}">
                            <option value="">{{ __('trips.offline.pick_vessel') }}</option>
                            <template x-for="v in vessels" :key="v.id"><option :value="v.id" x-text="v.name"></option></template>
                        </select>
                    </div>
                    <div>
                        <label for="off-vehicle" class="{{ $label }}">{{ __('trips.fields.vehicle') }}</label>
                        <input id="off-vehicle" x-model="load.vehicle" list="off-plates" autocapitalize="characters" autocomplete="off" required maxlength="40" class="{{ $field }}">
                        <datalist id="off-plates"><template x-for="plate in boot?.plates || []" :key="plate"><option :value="plate"></option></template></datalist>
                    </div>
                    <div>
                        <label for="off-carrier" class="{{ $label }}">{{ __('trips.fields.carrier') }}</label>
                        <select id="off-carrier" x-model="load.carrier" class="{{ $field }}">
                            <option value="">{{ __('ui.none') }}</option>
                            <template x-for="c in boot?.carriers || []" :key="c.id"><option :value="c.id" x-text="c.name"></option></template>
                        </select>
                    </div>
                    <div>
                        <label for="off-driver" class="{{ $label }}">{{ __('trips.fields.driver') }}</label>
                        <select id="off-driver" x-model="load.driver" class="{{ $field }}">
                            <option value="">{{ __('ui.none') }}</option>
                            <template x-for="d in boot?.drivers || []" :key="d.id"><option :value="d.id" x-text="d.name"></option></template>
                        </select>
                    </div>
                    <div>
                        <label for="off-seals" class="{{ $label }}">{{ __('trips.fields.seals') }}</label>
                        <input id="off-seals" x-model="load.seals" maxlength="500" class="{{ $field }}">
                    </div>
                </div>
                @include('trips.partials.offline-weights', ['model' => 'load', 'prefix' => 'off-load'])
                <x-button class="w-full sm:w-auto">{{ __('trips.offline.queue_load') }}</x-button>
            </form>
        </x-card>

        <x-card :title="__('trips.arrival.title')" :description="__('trips.arrival.help')">
            <form class="space-y-3" @submit.prevent="queueArrival()">
                <div>
                    <label for="off-leg" class="{{ $label }}">{{ __('trips.fields.leg') }}</label>
                    <select id="off-leg" x-model="arrival.leg" required class="{{ $field }}">
                        <option value="">{{ __('trips.offline.pick_truck') }}</option>
                        <template x-for="l in openLegs" :key="l.key"><option :value="l.key" x-text="l.label"></option></template>
                    </select>
                </div>
                @include('trips.partials.offline-weights', ['model' => 'arrival', 'prefix' => 'off-arrival'])
                <x-button class="w-full sm:w-auto">{{ __('trips.offline.queue_arrival') }}</x-button>
            </form>
        </x-card>

        <x-card :title="__('trips.offline.queue_title')">
            <p x-show="items.length === 0" class="text-sm text-slate-500">{{ __('trips.offline.queue_empty') }}</p>
            <ul class="divide-y divide-slate-100" data-queue>
                <template x-for="item in items.slice().reverse()" :key="item.id">
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm" :data-item-status="item.status">
                        <div>
                            <span class="font-mono font-semibold" x-text="item.kind === 'load' ? item.payload.vehicle : (openLegLabel(item) || '—')"></span>
                            <span class="text-slate-500" x-text="item.kind === 'load' ? @js(__('trips.offline.kind_load')) : @js(__('trips.offline.kind_arrival'))"></span>
                            <span class="text-slate-500" x-text="item.payload.measured_at.replace('T', ' ')"></span>
                            <span x-show="item.server" class="text-slate-500" x-text="item.server ? '#' + item.server.sequence : ''"></span>
                            <p x-show="item.error" class="text-red-700" x-text="item.error"></p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="rounded-full px-2 py-0.5 text-xs font-medium"
                                  :class="{ 'bg-amber-100 text-amber-800': item.status === 'pending', 'bg-emerald-100 text-emerald-800': item.status === 'synced', 'bg-red-100 text-red-800': item.status === 'failed' }"
                                  x-text="{ pending: @js(__('trips.offline.pending')), synced: @js(__('trips.offline.synced')), failed: @js(__('trips.offline.failed')) }[item.status]"></span>
                            <button type="button" x-show="item.status === 'failed'" class="min-h-11 px-2 text-brand-600" @click="retry(item)">{{ __('trips.offline.retry') }}</button>
                            <button type="button" x-show="item.status !== 'pending'" class="min-h-11 px-2 text-slate-500" @click="discard(item)">{{ __('trips.offline.remove') }}</button>
                        </div>
                    </li>
                </template>
            </ul>
        </x-card>
    </div>
</x-layouts.app>
