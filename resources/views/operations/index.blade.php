@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
<x-layouts.app :title="__('operations.title')">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <p class="max-w-2xl text-sm text-slate-600">{{ __('operations.subtitle') }}</p>
        <div class="flex flex-wrap gap-2">
            <x-button variant="secondary" :href="route('operations.export', request()->query())">{{ __('ui.export_csv') }}</x-button>
            @can('create', App\Models\Operation::class)
                <x-button :href="route('operations.create')">{{ __('operations.new') }}</x-button>
            @endcan
        </div>
    </div>

    @if ($attentionCount > 0)
        <div class="flex flex-col gap-2 rounded-xl border border-amber-200 bg-amber-50 p-4 sm:flex-row sm:items-center sm:justify-between">
            <p class="text-sm font-medium text-amber-900">{{ trans_choice('operations.attention_banner', $attentionCount, ['count' => $attentionCount]) }}</p>
            @unless ($filters['attention'] ?? false)
                <x-button variant="secondary" :href="route('operations.index', ['attention' => 1])">{{ __('operations.show_attention') }}</x-button>
            @endunless
        </div>
    @else
        <p class="text-sm text-emerald-700">{{ __('operations.attention_none') }}</p>
    @endif

    <form method="GET" action="{{ route('operations.index') }}" class="surface grid gap-3 p-4 sm:p-5 sm:grid-cols-2 lg:grid-cols-[1fr_14rem_auto_auto] lg:items-end">
        <x-input name="q" type="search" :label="__('operations.search')" :value="$filters['q'] ?? null" />
        <x-select name="status" :label="__('operations.fields.status')" :options="$statusOptions" :selected="$filters['status'] ?? null" :placeholder="__('operations.all_open')" />
        <label class="flex min-h-11 items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="attention" value="1" class="h-4 w-4 rounded border-slate-300" @checked($filters['attention'] ?? false)>
            {{ __('operations.attention_only') }}
        </label>
        <x-button variant="secondary">{{ __('ui.filter') }}</x-button>
    </form>

    @if ($operations->isEmpty())
        <x-card><p class="text-sm text-slate-500">{{ __('operations.empty') }}</p></x-card>
    @else
        {{-- One list, hairline-separated: a page of operations reads as a list, not a stack of cards.
             The vessel leads each row because that is what people look for. --}}
        <ul class="divide-y divide-slate-200 overflow-hidden surface">
            @foreach ($operations as $operation)
                @php
                    $reasons = $attention->reasons($operation);
                @endphp
                <li>
                    <a href="{{ route('operations.show', $operation) }}" class="block px-4 py-4 transition-colors hover:bg-slate-50 sm:px-5">
                        <div class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-1">
                            <p class="text-lg font-semibold text-slate-900">
                                {{ $operation->vessel?->name ?? __('operations.no_vessel') }}@if (($operation->operation_vessels_count ?? 0) > 1) <span class="align-middle font-sans text-xs font-medium text-brass-700">{{ __('operations.vessels.and_more', ['count' => $operation->operation_vessels_count - 1]) }}</span>@endif
                                <span class="text-slate-300">·</span> <span class="font-sans text-base font-normal text-slate-600">{{ $operation->commodity->name }}</span>
                            </p>
                            @include('operations.partials.status-badge', ['status' => $operation->status])
                        </div>

                        <div class="mt-1.5 flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-slate-500">
                            <span class="font-mono text-xs text-slate-400">{{ $operation->reference }}</span>
                            <span>{{ $operation->loadPort->label() }} → {{ $operation->dischargePort->label() }}</span>
                            @if ($operation->blQuantity())
                                <span class="tabular-nums">BL {{ $quantities->format($operation->blQuantity(), $operation->commodity->default_unit, scale: 3) }}</span>
                            @endif
                            @if ($operation->eta_discharge)
                                <span>{{ __('operations.eta', ['port' => $operation->dischargePort->unlocode ?? $operation->dischargePort->name]) }}: <x-datetime :value="$operation->eta_discharge" :zone="$operation->dischargePort->zone()" /></span>
                            @endif
                        </div>

                        @if ($reasons !== [])
                            <ul class="mt-2 space-y-0.5">
                                @foreach ($reasons as $reason)
                                    <li class="text-sm text-amber-800">⚠ {{ $reason->label() }}</li>
                                @endforeach
                            </ul>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
        {{ $operations->links() }}
    @endif
</x-layouts.app>
