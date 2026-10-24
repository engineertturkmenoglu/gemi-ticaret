<x-layouts.app :title="__('finance.rates_title')">
    <p class="max-w-3xl text-sm text-slate-600">{{ __('finance.rates_subtitle', ['currency' => $reportingCurrency]) }}</p>

    @foreach (['rate', 'source', 'rate_date', 'base_currency', 'quote_currency'] as $key)
        @error($key)<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror
    @endforeach

    @can('create', App\Models\CurrencyRate::class)
        <x-card :title="__('integrations.rates.title')" :description="__('integrations.rates.help')">
        @error('feed')<div role="alert" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" data-feed-error>{{ $message }}</div>@enderror

        @if ($feed === null)
            <p class="text-sm text-slate-600" data-feed-off>{{ __('integrations.rates.off') }}</p>
        @else
            <div class="flex flex-col gap-2 sm:flex-row sm:items-end">
                <p class="flex-1 text-sm text-slate-700" data-feed="{{ $feed }}">{{ __('integrations.rates.on', ['provider' => $feed]) }}</p>
                @if ($canSync)
                    <form method="POST" action="{{ route('settings.exchange-rates.sync') }}" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                        @csrf
                        <div class="w-44"><x-input type="date" name="date" :label="__('integrations.rates.date')" :value="$today" :max="$today" /></div>
                        <x-button variant="secondary" data-sync-rates>{{ __('integrations.rates.sync') }}</x-button>
                    </form>
                @endif
            </div>
        @endif

        @if ($feedCalls->isNotEmpty())
            <ul class="mt-4 divide-y divide-slate-100 text-sm">
                @foreach ($feedCalls as $call)
                    <li class="flex flex-wrap items-baseline justify-between gap-2 py-2" data-feed-call="{{ $call->outcome->value }}">
                        <span class="text-slate-700">{{ $call->provider }} · {{ $call->subject }}</span>
                        <span class="text-slate-600">
                            {{ $call->outcome->label() }}
                            @if ($call->outcome === App\Domain\Integrations\Enums\IntegrationOutcome::Succeeded) · {{ __('integrations.rates.items', ['count' => $call->items]) }} @endif
                            @if ($call->error_key) · <span class="text-red-700">{{ __($call->error_key, ['detail' => (string) $call->error_detail]) }}</span> @endif
                            · <x-datetime :value="$call->created_at" />
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>

    <x-card :title="__('finance.add_rate')" :description="__('finance.add_rate_help')">
            <form method="POST" action="{{ route('settings.exchange-rates.store') }}" class="grid gap-3 sm:grid-cols-3 lg:grid-cols-6 lg:items-end">
                @csrf
                <x-input name="base_currency" :label="__('finance.fields.base')" value="{{ old('base_currency', 'USD') }}" maxlength="3" required autocapitalize="characters" />
                <x-input name="quote_currency" :label="__('finance.fields.quote')" value="{{ old('quote_currency', $reportingCurrency) }}" maxlength="3" required autocapitalize="characters" />
                <x-input name="rate" inputmode="decimal" :label="__('finance.fields.rate')" :value="old('rate')" required />
                <x-input name="rate_date" type="date" :label="__('finance.fields.rate_date')" :value="old('rate_date', $today)" required />
                <x-input name="source" :label="__('finance.fields.source')" :value="old('source')" :hint="__('finance.hints.source')" required />
                <x-button>{{ __('ui.save') }}</x-button>
            </form>
        </x-card>
    @endcan

    <form method="GET" action="{{ route('settings.exchange-rates.index') }}" class="surface grid gap-3 p-4 sm:p-5 sm:grid-cols-[14rem_auto] sm:items-end">
        <x-input name="pair" :label="__('finance.fields.pair')" :value="$filters['pair']" placeholder="USD/TRY" />
        <x-button variant="secondary">{{ __('ui.filter') }}</x-button>
    </form>

    <x-card :title="__('finance.rates_list')">
        @if ($rates->isEmpty())
            <p class="text-sm text-slate-500" data-empty>{{ __('finance.no_rates') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th class="px-2 py-2.5">{{ __('finance.fields.pair') }}</th><th class="px-2 py-2.5 text-right">{{ __('finance.fields.rate') }}</th><th class="px-2 py-2.5">{{ __('finance.fields.rate_date') }}</th><th class="px-2 py-2.5">{{ __('finance.fields.source') }}</th><th class="px-2 py-2.5">{{ __('finance.fields.scope') }}</th><th class="px-2 py-2.5"></th></tr></thead>
                    <tbody>
                        @foreach ($rates as $rate)
                            <tr class="border-t border-slate-100" data-rate="{{ $rate->pair() }}">
                                <td class="whitespace-nowrap px-2 py-1 font-medium">{{ $rate->pair() }}</td>
                                <td class="whitespace-nowrap px-2 py-1 text-right font-mono">{{ rtrim(rtrim($rate->rate, '0'), '.') }}</td>
                                <td class="whitespace-nowrap px-2 py-1">{{ $rate->rate_date->format('d.m.Y') }}</td>
                                <td class="px-2 py-2.5">{{ $rate->source }}@if ($rate->notes)<br><span class="text-xs text-slate-500">{{ $rate->notes }}</span>@endif</td>
                                <td class="px-2 py-2.5 text-xs">{{ $rate->isGlobal() ? __('finance.platform_rate') : ($rate->createdBy?->name ?? __('finance.company_rate')) }}</td>
                                <td class="px-2 py-2.5 text-right">
                                    @can('delete', $rate)
                                        <form method="POST" action="{{ route('settings.exchange-rates.destroy', $rate) }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-button variant="secondary" data-delete-rate>{{ __('ui.delete') }}</x-button>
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
