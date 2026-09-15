<x-layouts.app :title="__('contracts.title')">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <p class="max-w-3xl text-sm text-slate-600">{{ __('contracts.subtitle') }}</p>
        @can('create', App\Models\Contract::class)
            <x-button :href="route('contracts.create')" class="w-full sm:w-auto">{{ __('contracts.new') }}</x-button>
        @endcan
    </div>

    <form method="GET" action="{{ route('contracts.index') }}" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-[1fr_14rem_12rem_auto] lg:items-end">
        <x-input name="q" type="search" :label="__('contracts.search')" :value="$filters['q'] ?? null" />
        <x-select name="type" :label="__('contracts.fields.contract_type')" :options="$typeOptions" :selected="$filters['type'] ?? null" :placeholder="__('contracts.all_types')" />
        <x-select name="status" :label="__('contracts.fields.status')" :options="$statusOptions" :selected="$filters['status'] ?? null" :placeholder="__('contracts.all_statuses')" />
        <x-button variant="secondary">{{ __('ui.filter') }}</x-button>
    </form>

    @if ($contracts->isEmpty())
        <x-card><p class="text-sm text-slate-500">{{ __('contracts.empty') }}</p></x-card>
    @else
        <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white shadow-sm">
            @foreach ($contracts as $contract)
                <li>
                    <a href="{{ route('contracts.show', $contract) }}" class="flex flex-col gap-1 p-4 hover:bg-slate-50 md:flex-row md:items-center md:justify-between">
                        <div class="min-w-0">
                            <p class="truncate font-medium text-slate-900">{{ $contract->reference }} · {{ $contract->counterparty->name }}</p>
                            <p class="text-sm text-slate-500">
                                {{ $contract->contract_type->label() }}
                                @if ($contract->commodity) · {{ $contract->commodity->name }} @endif
                                · {{ trans_choice('contracts.operations_count', $contract->operations_count, ['count' => $contract->operations_count]) }}
                            </p>
                        </div>
                        <span class="self-start rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700 md:self-center">{{ $contract->status->label() }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        {{ $contracts->links() }}
    @endif
</x-layouts.app>
