<x-layouts.app :title="$operation ? __('operations.edit').' '.$operation->reference : __('operations.new')">
    <form method="POST" action="{{ $operation ? route('operations.update', $operation) : route('operations.store') }}" class="space-y-6">
        @csrf
        @if ($operation) @method('PUT') @endif

        @if ($locked)
            <p class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-600">{{ __('operations.key_data_locked') }}</p>
        @endif

        <x-card :title="__('operations.sections.cargo')">
            <div class="grid gap-4 md:grid-cols-2">
                <x-input name="title" :label="__('operations.fields.title')" :value="$operation?->title" optional />
                <x-select name="commodity" :label="__('operations.fields.commodity')" :options="$commodities" :selected="$operation?->commodity->ulid" :placeholder="''" required />
                <x-select name="load_port" :label="__('operations.fields.load_port')" :options="$ports" :selected="$operation?->loadPort->ulid" :placeholder="''" required />
                <x-select name="discharge_port" :label="__('operations.fields.discharge_port')" :options="$ports" :selected="$operation?->dischargePort->ulid" :placeholder="''" required />
                <div class="grid grid-cols-[1fr_10rem] gap-2">
                    <x-input name="bl_quantity" inputmode="decimal" :label="__('operations.fields.bl_quantity')" :value="$operation?->bl_quantity_original !== null ? rtrim(rtrim($operation->bl_quantity_original, '0'), '.') : null" optional />
                    <x-select name="bl_quantity_unit" :label="__('operations.fields.bl_quantity_unit')" :options="$units" :selected="$operation?->bl_quantity_unit ?? 't'" />
                </div>
                <x-input name="bl_date" type="date" :label="__('operations.fields.bl_date')" :value="$operation?->bl_date?->format('Y-m-d')" optional />
            </div>
        </x-card>

        <x-card :title="__('operations.sections.parties')">
            <div class="grid gap-4 md:grid-cols-2">
                <x-select name="vessel" :label="__('operations.fields.vessel')" :options="$vessels" :selected="$operation?->vessel?->ulid" :placeholder="__('ui.none')" :hint="__('operations.hints.vessel')" />
                <x-select name="supplier" :label="__('operations.fields.supplier')" :options="$suppliers" :selected="$operation?->supplier?->ulid" :placeholder="__('ui.none')" />
                <x-select name="buyer" :label="__('operations.fields.buyer')" :options="$buyers" :selected="$operation?->buyer?->ulid" :placeholder="__('ui.none')" />
                <x-select name="agent" :label="__('operations.fields.agent')" :options="$agents" :selected="$operation?->agent?->ulid" :placeholder="__('ui.none')" />
            </div>
        </x-card>

        <x-card :title="__('operations.sections.schedule')">
            <div class="grid gap-4 md:grid-cols-3">
                <x-input name="laycan_start" type="date" :label="__('operations.fields.laycan_start')" :value="$operation?->laycan_start?->format('Y-m-d')" optional />
                <x-input name="laycan_end" type="date" :label="__('operations.fields.laycan_end')" :value="$operation?->laycan_end?->format('Y-m-d')" optional />
                <x-input name="eta_discharge" type="datetime-local" :label="__('operations.fields.eta_discharge')" :value="$etaLocal" :hint="__('operations.hints.eta_discharge')" optional />
            </div>
            <div class="mt-4">
                <label for="notes" class="block text-sm font-medium text-slate-700">{{ __('operations.fields.notes') }}</label>
                <textarea id="notes" name="notes" rows="3" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 sm:text-sm">{{ old('notes', $operation?->notes) }}</textarea>
            </div>
        </x-card>

        <div class="flex flex-col gap-2 sm:flex-row">
            <x-button>{{ __('ui.save') }}</x-button>
            <x-button variant="secondary" :href="$operation ? route('operations.show', $operation) : route('operations.index')">{{ __('ui.cancel') }}</x-button>
        </div>
    </form>
</x-layouts.app>
