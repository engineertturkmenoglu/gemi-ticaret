@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
@php
    $unit = fn (?string $u) => $u !== null ? App\Domain\Measurement\Enums\UnitOfMeasure::from($u) : null;
    $terms = array_filter([
        __('contracts.fields.counterparty') => $contract->counterparty->name,
        __('contracts.fields.commodity') => $contract->commodity?->name,
        __('contracts.fields.contract_date') => $contract->contract_date?->isoFormat('D MMM YYYY'),
        __('contracts.fields.incoterm') => $contract->incoterm ? $contract->incoterm->value.($contract->incoterm_variant ? ' · '.$contract->incoterm_variant->label() : '') : null,
        __('contracts.fields.cargo_handling') => $contract->cargo_handling?->label(),
        __('contracts.fields.inland_logistics') => $contract->effectiveInlandLogistics() !== null
            ? $contract->effectiveInlandLogistics()->label().($contract->inlandLogisticsStated() ? '' : ' · '.__('contracts.inland_logistics.from_incoterm', ['incoterm' => $contract->incoterm?->value ?? '—']))
            : null,
        __('contracts.fields.load_port') => $contract->loadPort?->label(),
        __('contracts.fields.discharge_port') => $contract->dischargePort?->label(),
        __('contracts.fields.laycan_start').' – '.__('contracts.fields.laycan_end') => $contract->laycan_start ? $contract->laycan_start->isoFormat('D MMM').' – '.$contract->laycan_end?->isoFormat('D MMM YYYY') : null,
        __('contracts.fields.quantity') => $contract->quantity() ? $quantities->format($contract->quantity(), $unit($contract->quantity_unit), 3).($contract->quantity_tolerance_pct !== null ? ' '.__('contracts.tolerance', ['pct' => rtrim(rtrim($contract->quantity_tolerance_pct, '0'), '.')]) : '') : null,
        __('contracts.fields.price_basis') => $contract->price_basis?->label(),
        __('contracts.fields.unit_price') => $contract->unitPrice() ? __('contracts.per_unit', ['price' => $contract->unitPrice()->format(), 'unit' => $unit($contract->price_unit)?->symbol()]) : null,
        __('contracts.fields.price_formula') => $contract->price_formula,
        __('contracts.fields.discharge_rate') => $contract->discharge_rate_base !== null ? $quantities->format(App\Domain\Measurement\ValueObjects\Quantity::fromStorage($contract->discharge_rate_base, $unit($contract->discharge_rate_unit)->dimension()), $unit($contract->discharge_rate_unit), 0) : null,
        __('contracts.fields.laytime_basis') => $contract->laytime_basis?->label(),
        __('contracts.fields.notice_time_hours') => $contract->notice_time_hours,
        __('contracts.fields.laytime_allowed_hours') => $contract->laytime_allowed_hours,
        __('contracts.fields.demurrage_rate_per_day') => $contract->demurrageRate() ? __('contracts.per_day', ['amount' => $contract->demurrageRate()->format()]) : null,
        __('contracts.fields.despatch_rate_per_day') => $contract->despatchRate() ? __('contracts.per_day', ['amount' => $contract->despatchRate()->format()]) : null,
        __('contracts.fields.claim_time_bar_days') => $contract->claim_time_bar_days,
        __('contracts.fields.notes') => $contract->notes,
    ], fn ($v) => $v !== null && $v !== '');
@endphp
<x-layouts.app :title="$contract->reference">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="flex flex-wrap items-center gap-2">
            <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ $contract->contract_type->label() }}</span>
            <span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs text-brand-700">{{ $contract->status->label() }}</span>
        </div>
        @can('update', $contract)
            <x-button variant="secondary" :href="route('contracts.edit', $contract)">{{ __('contracts.edit') }}</x-button>
        @endcan
    </div>

    <x-card>
        <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($terms as $label => $value)
                <div class="min-w-0"><dt class="text-slate-500">{{ $label }}</dt><dd class="whitespace-pre-line break-words font-medium text-slate-800">{{ $value }}</dd></div>
            @endforeach
        </dl>
    </x-card>

    <x-card :title="__('contracts.linked_operations')">
        @error('operation') <p role="alert" class="mb-2 text-sm text-red-600">{{ $message }}</p> @enderror
        @if ($contract->operations->isEmpty())
            <p class="text-sm text-slate-500">{{ __('contracts.no_operations') }}</p>
        @else
            <ul class="divide-y divide-slate-100">
                @foreach ($contract->operations as $operation)
                    <li class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <a href="{{ route('operations.show', $operation) }}" class="min-w-0 text-sm">
                            <span class="font-mono text-slate-500">{{ $operation->reference }}</span>
                            <span class="font-medium text-brand-600">{{ $operation->vessel?->name ?? __('operations.no_vessel') }}</span>
                            <span class="text-slate-500">· {{ $operation->status->label() }}</span>
                        </a>
                        @can('link', $contract)
                            <form method="POST" action="{{ route('contracts.operations.unlink', [$contract, $operation]) }}">
                                @csrf
                                @method('DELETE')
                                <x-button variant="secondary">{{ __('contracts.unlink') }}</x-button>
                            </form>
                        @endcan
                    </li>
                @endforeach
            </ul>
        @endif

        @can('link', $contract)
            @if ($linkableOperations !== [])
                <form method="POST" action="{{ route('contracts.operations.link', $contract) }}" class="mt-4 flex flex-col gap-2 border-t border-slate-100 pt-4 sm:flex-row sm:items-end">
                    @csrf
                    <div class="flex-1"><x-select name="operation" :label="__('contracts.fields.operation')" :options="$linkableOperations" /></div>
                    <x-button>{{ __('contracts.link') }}</x-button>
                </form>
            @endif
        @endcan
    </x-card>

    @can('propose', $contract)
        <x-card :title="__('ai.proposal.extract_title')" :description="__('ai.proposal.extract_help')">
            @error('ai')<div role="alert" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" data-ai-error>{{ $message }}</div>@enderror

            @if ($openProposal)
                <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" data-open-proposal>
                    {{ __('ai.proposal.open', ['document' => $openProposal->source_name ?? '—', 'count' => $openProposal->pendingCount()]) }}
                    <a href="{{ route('ai-proposals.show', $openProposal) }}" class="font-semibold underline">{{ __('ai.proposal.review') }}</a>
                </p>
            @elseif (! $aiEnabled)
                <p class="text-sm text-slate-600" data-ai-off>{{ __('ai.explain.disabled') }}</p>
            @elseif ($readableDocuments === [])
                <p class="text-sm text-slate-600" data-no-documents>{{ __('ai.proposal.no_documents') }}</p>
            @else
                <form method="POST" action="{{ route('contracts.term-proposals.store', $contract) }}" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                    @csrf
                    <div class="flex-1"><x-select name="document" :label="__('documents.fields.title')" :options="$readableDocuments" /></div>
                    <x-button variant="secondary" data-extract>{{ __('ai.proposal.extract') }}</x-button>
                </form>
            @endif
        </x-card>
    @endcan

    @can(App\Domain\Identity\Enums\Permission::DocumentsView->value)
        @include('documents.panel', ['parent' => $contract, 'documents' => $documents])
    @endcan
</x-layouts.app>
