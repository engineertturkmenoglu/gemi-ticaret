@php
    use App\Domain\Invoicing\Enums\InvoiceDirection;
    use App\Domain\Invoicing\Enums\InvoiceStage;
    use App\Domain\Invoicing\Enums\InvoiceStatus;
    $statusClass = fn (InvoiceStatus $s) => match ($s) {
        InvoiceStatus::Paid => 'bg-emerald-50 text-emerald-800',
        InvoiceStatus::Rejected, InvoiceStatus::Cancelled => 'bg-red-50 text-red-800',
        InvoiceStatus::Approved, InvoiceStatus::Issued, InvoiceStatus::Received => 'bg-sky-50 text-sky-900',
        default => 'bg-slate-100 text-slate-700',
    };
@endphp
<x-layouts.app :title="__('invoices.title')">
    <p class="text-sm text-slate-600">{{ __('invoices.subtitle') }}</p>

    @foreach (['contract', 'counterparty', 'number', 'currency', 'quantity', 'status'] as $key)
        @error($key)<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror
    @endforeach

    <form method="GET" action="{{ route('invoices.index') }}" class="grid gap-2 sm:grid-cols-[1fr_1fr_1fr_auto] sm:items-end">
        <x-select name="operation" :label="__('invoices.fields.operation')" :options="$operations" :selected="$filters['operation'] ?? null" :placeholder="__('anomalies.all')" />
        <x-select name="direction" :label="__('invoices.fields.direction')" :options="collect(InvoiceDirection::cases())->mapWithKeys(fn ($d) => [$d->value => $d->label()])->all()" :selected="$filters['direction'] ?? null" :placeholder="__('anomalies.all')" />
        <x-select name="status" :label="__('invoices.fields.status')" :options="collect(InvoiceStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" :selected="$filters['status'] ?? null" :placeholder="__('anomalies.all')" />
        <x-button variant="secondary">{{ __('ui.filter') }}</x-button>
    </form>

    @if ($operation)
        @can('create', [App\Models\Invoice::class, $operation])
            <x-card :title="__('invoices.generate_title')" :description="__('invoices.generate_help')">
                <form method="POST" action="{{ route('operations.invoices.generate', $operation) }}" class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
                    @csrf
                    <x-select name="contract" :label="__('invoices.fields.contract')" :options="$contracts" />
                    <x-select name="stage" :label="__('invoices.fields.stage')" :options="collect(InvoiceStage::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" selected="provisional" />
                    <x-button data-generate-invoice>{{ __('invoices.generate') }}</x-button>
                </form>
            </x-card>

            <x-card :title="__('invoices.record_title')" :description="__('invoices.record_help')">
                <form method="POST" action="{{ route('operations.invoices.store', $operation) }}" class="space-y-3">
                    @csrf
                    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                        <x-select name="direction" :label="__('invoices.fields.direction')" :options="collect(InvoiceDirection::cases())->mapWithKeys(fn ($d) => [$d->value => $d->label()])->all()" selected="payable" />
                        <x-select name="stage" :label="__('invoices.fields.stage')" :options="collect(InvoiceStage::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()" selected="final" />
                        <x-select name="counterparty" :label="__('invoices.fields.counterparty')" :options="$counterparties" />
                        <x-input name="number" :label="__('invoices.fields.number')" :hint="__('invoices.hints.number')" />
                        <x-input name="issue_date" type="date" :label="__('invoices.fields.issue_date')" :value="$today" required />
                        <x-input name="due_date" type="date" :label="__('invoices.fields.due_date')" optional />
                        <x-input name="currency" :label="__('invoices.fields.currency')" :value="$currency" maxlength="3" required autocapitalize="characters" />
                        <x-input name="exchange_rate" inputmode="decimal" :label="__('invoices.fields.exchange_rate', ['currency' => $currency])" :hint="__('invoices.hints.exchange_rate')" optional />
                        <x-input name="tax_amount" inputmode="decimal" :label="__('invoices.fields.tax')" optional />
                    </div>
                    <x-button variant="secondary">{{ __('invoices.record') }}</x-button>
                </form>
            </x-card>
        @endcan
    @endif

    @if ($invoices->isEmpty())
        <x-card><p class="text-sm text-slate-500" data-empty>{{ __('invoices.none') }}</p></x-card>
    @else
        <ul class="divide-y divide-slate-200 overflow-hidden rounded-xl border border-slate-200 bg-white">
            @foreach ($invoices as $invoice)
                <li data-invoice="{{ $invoice->number }}">
                    <a href="{{ route('invoices.show', $invoice) }}" class="block px-4 py-4 transition-colors hover:bg-slate-50 sm:px-5">
                        <span class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold text-slate-900">{{ $invoice->number }} · {{ $invoice->counterparty->name }}</span>
                            <span class="flex gap-1">
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs">{{ $invoice->direction->label() }} · {{ $invoice->stage->label() }}</span>
                                <span class="rounded-full px-2 py-0.5 text-xs {{ $statusClass($invoice->status) }}" data-invoice-status="{{ $invoice->status->value }}">{{ $invoice->status->label() }}</span>
                            </span>
                        </span>
                        <span class="mt-1 block text-sm text-slate-600">{{ $invoice->money()->format() }} · {{ $invoice->operation->reference }} · {{ $invoice->issue_date->format('d.m.Y') }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
        {{ $invoices->links() }}
    @endif
</x-layouts.app>
