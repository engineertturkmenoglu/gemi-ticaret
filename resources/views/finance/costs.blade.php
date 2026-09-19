@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
@php
    use App\Domain\Finance\Enums\CostSource;
    $canManage = auth()->user()?->can('manage', [App\Models\Cost::class, $operation]);
@endphp
<x-layouts.app :title="__('finance.costs_title').' · '.$operation->reference">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <x-operation-nav :operation="$operation" current="costs" />
            <p class="mt-1 text-sm text-slate-600">{{ __('finance.costs_subtitle', ['currency' => $currency]) }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('operations.pnl', $operation) }}" class="flex min-h-11 items-center rounded-lg border border-slate-300 bg-white px-4 text-sm font-medium text-slate-700 hover:bg-slate-50" data-open-pnl>{{ __('finance.pnl.open') }}</a>
            @if ($canManage)
                <form method="POST" action="{{ route('operations.costs.sync', $operation) }}">
                    @csrf
                    <x-button variant="secondary" data-sync-costs>{{ __('finance.sync_costs') }}</x-button>
                </form>
            @endif
        </div>
    </div>

    @foreach (['amount', 'description', 'cost', 'incurred_on', 'document', 'exchange_rate'] as $key)
        @error($key)<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror
    @endforeach

    <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="col-span-2 rounded-xl border border-slate-200 bg-white p-4">
            <dt class="text-xs text-slate-500">{{ __('finance.net_cost', ['currency' => $currency]) }}</dt>
            <dd class="mt-1 text-2xl font-semibold" data-total-cost>{{ $totalConverted->format() }}</dd>
            @if ($unconverted !== [])
                <dd class="mt-1 text-xs text-amber-800" data-unconverted>{{ __('finance.unconverted', ['count' => count($unconverted)]) }}</dd>
            @endif
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4"><dt class="text-xs text-slate-500">{{ __('finance.lines') }}</dt><dd class="mt-1 text-xl font-semibold">{{ $lines->count() }}</dd></div>
        <div class="rounded-xl border border-slate-200 bg-white p-4"><dt class="text-xs text-slate-500">{{ __('finance.derived_lines') }}</dt><dd class="mt-1 text-xl font-semibold">{{ $lines->where('source', '!=', CostSource::Manual)->count() }}</dd></div>
    </dl>

    <x-card :title="__('finance.by_category')">
        @if ($byCategory === [])
            <p class="text-sm text-slate-500" data-empty>{{ __('finance.no_costs') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead class="text-xs text-slate-500"><tr><th class="px-2 py-1">{{ __('finance.fields.category') }}</th><th class="px-2 py-1">{{ __('finance.original_currency') }}</th><th class="px-2 py-1 text-right">{{ __('finance.in_currency', ['currency' => $currency]) }}</th></tr></thead>
                    <tbody>
                        @foreach ($byCategory as $row)
                            <tr class="border-t border-slate-100" data-category="{{ $row['category']->value }}">
                                <td class="px-2 py-1">{{ $row['category']->label() }}@if ($row['category']->isCredit())<span class="ml-1 rounded bg-emerald-50 px-1 text-xs text-emerald-800">{{ __('finance.credit') }}</span>@endif</td>
                                <td class="px-2 py-1 text-xs">@foreach ($row['currencies'] as $code => $amount){{ App\Domain\Money\ValueObjects\Money::of($amount, $code)->format() }}@if (! $loop->last) · @endif @endforeach</td>
                                <td class="whitespace-nowrap px-2 py-1 text-right font-medium">{{ $row['converted']?->format() ?? __('finance.no_rate') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>

    <x-card :title="__('finance.cost_lines')">
        @if ($lines->isEmpty())
            <p class="text-sm text-slate-500">{{ __('finance.no_costs') }}</p>
        @else
            <ul class="divide-y divide-slate-100 text-sm">
                @foreach ($lines as $cost)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-cost="{{ $cost->category->value }}" data-cost-source="{{ $cost->source->value }}">
                        <div class="min-w-0">
                            <p class="font-medium text-slate-900">{{ $cost->description }}</p>
                            <p class="text-xs text-slate-500">
                                {{ $cost->category->label() }} · {{ $cost->status->label() }} · {{ $cost->source->label() }}
                                @if ($cost->counterparty) · {{ $cost->counterparty->name }} @endif
                                · {{ $cost->incurred_on->format('d.m.Y') }}
                                @if ($cost->quantity()) · {{ $quantities->format($cost->quantity(), scale: 3) }} @endif
                                @if ($cost->unit_rate) · {{ $cost->unit_rate }} {{ $cost->currency }}{{ $cost->unit ? '/'.$cost->unit : '' }} @endif
                                @if ($cost->exchange_rate !== null && $cost->exchange_rate_to !== null)
                                    · <span data-booked-rate="{{ $cost->exchange_rate_source }}">{{ __('finance.booked_at', ['rate' => rtrim(rtrim($cost->exchange_rate, '0'), '.'), 'currency' => $cost->exchange_rate_to, 'source' => $cost->exchange_rate_source]) }}</span>
                                @endif
                            </p>
                        </div>
                        <div class="flex items-center gap-3">
                            <span @class(['font-semibold', 'text-emerald-700' => $cost->category->isCredit()])>{{ $cost->category->isCredit() ? '−' : '' }}{{ $cost->money()->format() }}</span>
                            @if ($canManage && $cost->source === CostSource::Manual)
                                <form method="POST" action="{{ route('costs.destroy', $cost) }}">
                                    @csrf
                                    @method('DELETE')
                                    <x-button variant="secondary" data-delete-cost>{{ __('ui.delete') }}</x-button>
                                </form>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>

    @if ($canManage)
        <x-card :title="__('finance.add_cost')">
            <form method="POST" action="{{ route('operations.costs.store', $operation) }}" class="space-y-3">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <x-select name="category" :label="__('finance.fields.category')" :options="$categories" :selected="old('category', 'port_charges')" />
                    <x-select name="status" :label="__('finance.fields.status')" :options="$statuses" :selected="old('status', 'confirmed')" />
                    <x-input name="amount" inputmode="decimal" :label="__('finance.fields.amount')" :value="old('amount')" required />
                    <x-input name="currency" :label="__('finance.fields.currency')" :value="old('currency', $currency)" maxlength="3" required autocapitalize="characters" />
                    <x-input name="incurred_on" type="date" :label="__('finance.fields.incurred_on')" :value="old('incurred_on', $today)" required />
                    <x-input name="exchange_rate" inputmode="decimal" :label="__('finance.fields.exchange_rate', ['currency' => $currency])" :value="old('exchange_rate')" :hint="__('finance.hints.exchange_rate')" optional />
                    <x-select name="counterparty" :label="__('finance.fields.counterparty')" :options="$counterparties" :selected="old('counterparty')" :placeholder="__('ui.none')" />
                    <x-select name="contract" :label="__('finance.fields.contract')" :options="$contracts" :selected="old('contract')" :placeholder="__('ui.none')" />
                    <x-select name="document" :label="__('finance.fields.document')" :options="$documents" :selected="old('document')" :placeholder="__('ui.none')" />
                </div>
                @if ($suggestedRates !== [])
                    <p class="text-xs text-slate-500">{{ __('finance.stored_rates') }}
                        @foreach ($suggestedRates as $code => $rate)<span class="font-medium text-slate-700">{{ $code }} {{ $rate }}</span>@if (! $loop->last) · @endif @endforeach
                    </p>
                @endif
                <x-input name="description" :label="__('finance.fields.description')" :value="old('description')" required />
                <x-button>{{ __('finance.add_cost') }}</x-button>
            </form>
        </x-card>
    @endif
</x-layouts.app>
