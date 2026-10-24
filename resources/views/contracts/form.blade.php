@php
    $dec = fn ($v) => $v === null ? null : rtrim(rtrim((string) $v, '0'), '.');
@endphp
<x-layouts.app :title="$contract ? __('contracts.edit') : __('contracts.new')">
    <form method="POST" action="{{ $contract ? route('contracts.update', $contract) : route('contracts.store') }}" class="space-y-6">
        @csrf
        @if ($contract) @method('PUT') @endif

        <x-card :title="__('contracts.sections.general')">
            <div class="grid gap-4 md:grid-cols-3">
                <x-select name="contract_type" :label="__('contracts.fields.contract_type')" :options="$typeOptions" :selected="$contract?->contract_type->value ?? 'sales'" />
                <x-input name="reference" :label="__('contracts.fields.reference')" :value="$contract?->reference" required />
                <x-select name="status" :label="__('contracts.fields.status')" :options="$statusOptions" :selected="$contract?->status->value ?? 'draft'" />
                <x-select name="counterparty" :label="__('contracts.fields.counterparty')" :options="$counterparties" :selected="$contract?->counterparty->ulid" :placeholder="''" required />
                <x-input name="contract_date" type="date" :label="__('contracts.fields.contract_date')" :value="$contract?->contract_date?->format('Y-m-d')" optional />
                <x-select name="incoterm" :label="__('contracts.fields.incoterm')" :options="$incoterms" :selected="$contract?->incoterm?->value" :placeholder="__('ui.none')" />
                <x-select name="incoterm_variant" :label="__('contracts.fields.incoterm_variant')" :options="$incotermVariantOptions" :selected="$contract?->incoterm_variant?->value" :placeholder="__('ui.none')" :hint="__('contracts.hints.incoterm_variant')" />
                <x-select name="cargo_handling" :label="__('contracts.fields.cargo_handling')" :options="$cargoHandlingOptions" :selected="$contract?->cargo_handling?->value" :placeholder="__('ui.none')" :hint="__('contracts.hints.cargo_handling')" />
                <x-select name="inland_logistics" :label="__('contracts.fields.inland_logistics')" :options="$inlandLogisticsOptions" :selected="$contract?->inland_logistics?->value" :placeholder="__('contracts.inland_logistics.follow_incoterm')" :hint="__('contracts.hints.inland_logistics')" />
            </div>
        </x-card>

        <x-card :title="__('contracts.sections.cargo')">
            <div class="grid gap-4 md:grid-cols-3">
                <x-select name="commodity" :label="__('contracts.fields.commodity')" :options="$commodities" :selected="$contract?->commodity?->ulid" :placeholder="__('ui.none')" />
                <x-select name="load_port" :label="__('contracts.fields.load_port')" :options="$ports" :selected="$contract?->loadPort?->ulid" :placeholder="__('ui.none')" />
                <x-select name="discharge_port" :label="__('contracts.fields.discharge_port')" :options="$ports" :selected="$contract?->dischargePort?->ulid" :placeholder="__('ui.none')" />
                <x-input name="laycan_start" type="date" :label="__('contracts.fields.laycan_start')" :value="$contract?->laycan_start?->format('Y-m-d')" optional />
                <x-input name="laycan_end" type="date" :label="__('contracts.fields.laycan_end')" :value="$contract?->laycan_end?->format('Y-m-d')" optional />
                <div class="grid grid-cols-[1fr_6rem] gap-2">
                    <x-input name="quantity" inputmode="decimal" :label="__('contracts.fields.quantity')" :value="$dec($contract?->quantity_original)" optional />
                    <x-select name="quantity_unit" :label="__('contracts.fields.quantity_unit')" :options="$units" :selected="$contract?->quantity_unit ?? 't'" />
                </div>
                <x-input name="quantity_tolerance_pct" inputmode="decimal" :label="__('contracts.fields.quantity_tolerance_pct')" :value="$dec($contract?->quantity_tolerance_pct)" :hint="__('contracts.hints.quantity_tolerance_pct')" optional />
            </div>
        </x-card>

        <x-card :title="__('contracts.sections.price')">
            <div class="grid gap-4 md:grid-cols-4">
                <x-select name="price_basis" :label="__('contracts.fields.price_basis')" :options="$priceBases" :selected="$contract?->price_basis?->value" :placeholder="__('ui.none')" />
                <x-input name="unit_price" inputmode="decimal" :label="__('contracts.fields.unit_price')" :value="$dec($contract?->unit_price)" :hint="__('contracts.hints.unit_price')" optional />
                <x-select name="price_currency" :label="__('contracts.fields.price_currency')" :options="$currencies" :selected="$contract?->price_currency ?? 'USD'" />
                <x-select name="price_unit" :label="__('contracts.fields.price_unit')" :options="$units" :selected="$contract?->price_unit ?? 't'" />
            </div>
            <div class="mt-4">
                <label for="price_formula" class="block text-sm font-medium text-slate-700">{{ __('contracts.fields.price_formula') }}</label>
                <textarea id="price_formula" name="price_formula" rows="2" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 sm:text-sm">{{ old('price_formula', $contract?->price_formula) }}</textarea>
                <p class="mt-1 text-xs text-slate-500">{{ __('contracts.hints.price_formula') }}</p>
                @error('price_formula') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
            </div>
        </x-card>

        <x-card :title="__('contracts.sections.laytime')">
            <div class="grid gap-4 md:grid-cols-3">
                <div class="grid grid-cols-[1fr_6rem] gap-2">
                    <x-input name="discharge_rate" inputmode="decimal" :label="__('contracts.fields.discharge_rate')" :value="$dischargeRateValue" optional />
                    <x-select name="discharge_rate_unit" :label="__('contracts.fields.discharge_rate_unit')" :options="$units" :selected="$contract?->discharge_rate_unit ?? 't'" />
                </div>
                <x-select name="laytime_basis" :label="__('contracts.fields.laytime_basis')" :options="$laytimeBases" :selected="$contract?->laytime_basis?->value" :placeholder="__('ui.none')" />
                <x-input name="notice_time_hours" type="number" :label="__('contracts.fields.notice_time_hours')" :value="$contract?->notice_time_hours" optional />
                <x-input name="laytime_allowed_hours" inputmode="decimal" :label="__('contracts.fields.laytime_allowed_hours')" :value="old('laytime_allowed_hours', $contract?->laytime_allowed_hours)" :hint="__('contracts.hints.laytime_allowed_hours')" optional />
                <x-input name="demurrage_rate_per_day" inputmode="decimal" :label="__('contracts.fields.demurrage_rate_per_day')" :value="$dec($contract?->demurrage_rate_per_day)" optional />
                <x-input name="despatch_rate_per_day" inputmode="decimal" :label="__('contracts.fields.despatch_rate_per_day')" :value="$dec($contract?->despatch_rate_per_day)" optional />
                <x-select name="demurrage_currency" :label="__('contracts.fields.demurrage_currency')" :options="$currencies" :selected="$contract?->demurrage_currency" :placeholder="__('ui.none')" />
                <x-input name="claim_time_bar_days" type="number" :label="__('contracts.fields.claim_time_bar_days')" :value="$contract?->claim_time_bar_days" :hint="__('contracts.hints.claim_time_bar_days')" optional />
            </div>
        </x-card>

        <div class="flex flex-col gap-2 sm:flex-row">
            <x-button>{{ __('ui.save') }}</x-button>
            <x-button variant="secondary" :href="$contract ? route('contracts.show', $contract) : route('contracts.index')">{{ __('ui.cancel') }}</x-button>
        </div>
    </form>
</x-layouts.app>
