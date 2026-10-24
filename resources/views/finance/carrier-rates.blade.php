<x-layouts.app :title="__('finance.carrier_rates_title')">
    @include('logistics.tabs', ['active' => 'carrier_rates'])
    <p class="max-w-3xl text-sm text-slate-600">{{ __('finance.carrier_rates_subtitle') }}</p>

    @foreach (['carrier', 'amount', 'valid_to', 'currency'] as $key)
        @error($key)<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror
    @endforeach

    @can('create', App\Models\CarrierRate::class)
        <x-card :title="__('finance.add_carrier_rate')" :description="__('finance.add_carrier_rate_help')">
            <form method="POST" action="{{ route('logistics.carrier-rates.store') }}" class="space-y-3">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <x-select name="carrier" :label="__('finance.fields.carrier')" :options="$carriers" :selected="old('carrier')" />
                    <x-select name="mode" :label="__('finance.fields.mode')" :options="$modes" :selected="old('mode', 'truck')" />
                    <x-select name="basis" :label="__('finance.fields.basis')" :options="$bases" :selected="old('basis', 'per_tonne')" />
                    <x-input name="amount" inputmode="decimal" :label="__('finance.fields.amount')" :value="old('amount')" required />
                    <x-input name="currency" :label="__('finance.fields.currency')" :value="old('currency', $currency)" maxlength="3" required autocapitalize="characters" />
                    <x-input name="minimum_charge" inputmode="decimal" :label="__('finance.fields.minimum_charge')" :value="old('minimum_charge')" optional />
                    <x-input name="valid_from" type="date" :label="__('finance.fields.valid_from')" :value="old('valid_from', $today)" required />
                    <x-input name="valid_to" type="date" :label="__('finance.fields.valid_to')" :value="old('valid_to')" optional />
                    <x-select name="commodity" :label="__('finance.fields.commodity')" :options="$commodities" :selected="old('commodity')" :placeholder="__('finance.any')" />
                    <x-select name="load_port" :label="__('finance.fields.load_port')" :options="$ports" :selected="old('load_port')" :placeholder="__('finance.any')" />
                    <x-select name="discharge_port" :label="__('finance.fields.discharge_port')" :options="$ports" :selected="old('discharge_port')" :placeholder="__('finance.any')" />
                    <x-input name="destination" :label="__('finance.fields.destination')" :value="old('destination')" :hint="__('finance.hints.destination')" optional />
                </div>
                <x-button>{{ __('ui.save') }}</x-button>
            </form>
        </x-card>
    @endcan

    <x-card :title="__('finance.carrier_rates_list')">
        @if ($rates->isEmpty())
            <p class="text-sm text-slate-500" data-empty>{{ __('finance.no_carrier_rates') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th class="px-2 py-2.5">{{ __('finance.fields.carrier') }}</th><th class="px-2 py-2.5">{{ __('finance.fields.scope_columns') }}</th><th class="px-2 py-2.5 text-right">{{ __('finance.fields.amount') }}</th><th class="px-2 py-2.5">{{ __('finance.fields.validity') }}</th><th class="px-2 py-2.5"></th></tr></thead>
                    <tbody>
                        @foreach ($rates as $rate)
                            <tr class="border-t border-slate-100" data-carrier-rate="{{ $rate->ulid }}">
                                <td class="px-2 py-2.5"><span class="font-medium">{{ $rate->carrier->name }}</span><br><span class="text-xs text-slate-500">{{ $rate->mode->label() }} · {{ $rate->basis->label() }}</span></td>
                                <td class="px-2 py-2.5 text-xs text-slate-600">
                                    {{ $rate->commodity?->name ?? __('finance.any_commodity') }}
                                    @if ($rate->loadPort || $rate->dischargePort) · {{ $rate->loadPort?->name ?? '—' }} → {{ $rate->dischargePort?->name ?? '—' }} @endif
                                    @if ($rate->destination) · {{ $rate->destination }} @endif
                                </td>
                                <td class="whitespace-nowrap px-2 py-1 text-right">{{ $rate->money()->format() }}@if ($rate->minimum())<br><span class="text-xs text-slate-500">{{ __('finance.minimum', ['amount' => $rate->minimum()?->format()]) }}</span>@endif</td>
                                <td class="whitespace-nowrap px-2 py-1 text-xs">{{ $rate->valid_from->format('d.m.Y') }} – {{ $rate->valid_to?->format('d.m.Y') ?? '…' }}</td>
                                <td class="px-2 py-2.5 text-right">
                                    @can('delete', $rate)
                                        <form method="POST" action="{{ route('logistics.carrier-rates.destroy', $rate) }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-button variant="secondary" data-delete-carrier-rate>{{ __('ui.delete') }}</x-button>
                                        </form>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $rates->links(null, ['inline' => true]) }}
        @endif
    </x-card>
</x-layouts.app>
