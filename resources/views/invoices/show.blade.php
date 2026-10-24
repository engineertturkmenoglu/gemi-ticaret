@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
@php
    use App\Domain\Invoicing\Enums\InvoiceStatus;
    $canManage = auth()->user()?->can('manage', $invoice);
    $canApprove = auth()->user()?->can('approve', $invoice);
    $time = app(App\Domain\Time\Services\DisplayTime::class);
@endphp
<x-layouts.app :title="$invoice->number">
    <x-operation-nav :operation="$invoice->operation" current="invoices" />

    <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <a href="{{ route('invoices.index') }}" class="text-sm text-brand-600 hover:underline">← {{ __('invoices.title') }}</a>
            <h1 class="mt-1 text-lg font-semibold text-slate-900">{{ $invoice->number }} · {{ $invoice->counterparty->name }}</h1>
            <p class="text-sm text-slate-600">
                {{ $invoice->direction->label() }} · {{ $invoice->stage->label() }} ·
                <a class="text-brand-600 hover:underline" href="{{ route('operations.show', $invoice->operation) }}">{{ $invoice->operation->reference }}</a>
                @if ($invoice->contract) · {{ $invoice->contract->reference }} @endif
                @if ($invoice->exchange_rate !== null && $invoice->exchange_rate_to !== null)
                    · <span data-booked-rate="{{ $invoice->exchange_rate_source }}">{{ __('invoices.booked_at', ['rate' => rtrim(rtrim($invoice->exchange_rate, '0'), '.'), 'currency' => $invoice->exchange_rate_to, 'source' => $invoice->exchange_rate_source]) }}</span>
                @endif
            </p>
        </div>
        <span class="self-start rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-700 ring-1 ring-inset ring-brand-200" data-invoice-status="{{ $invoice->status->value }}">{{ $invoice->status->label() }}</span>
    </div>

    @foreach (['status', 'reason', 'amount', 'description'] as $key)
        @error($key)<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror
    @endforeach

    <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-white p-3"><dt class="text-xs text-slate-500">{{ __('invoices.fields.total') }}</dt><dd class="mt-1 text-xl font-semibold" data-invoice-total>{{ $invoice->money()->format() }}</dd>@if ($invoice->tax())<dd class="text-xs text-slate-500">{{ __('invoices.tax_line', ['amount' => $invoice->tax()?->format()]) }}</dd>@endif</div>
        <div class="rounded-xl border border-slate-200 bg-white p-3"><dt class="text-xs text-slate-500">{{ __('invoices.fields.issue_date') }}</dt><dd class="mt-1 text-lg font-semibold">{{ $invoice->issue_date->format('d.m.Y') }}</dd>@if ($invoice->due_date)<dd class="text-xs text-slate-500">{{ __('invoices.due', ['date' => $invoice->due_date->format('d.m.Y')]) }}</dd>@endif</div>
        <div class="rounded-xl border border-slate-200 bg-white p-3"><dt class="text-xs text-slate-500">{{ __('invoices.fields.lines') }}</dt><dd class="mt-1 text-lg font-semibold">{{ $invoice->lines->count() }}</dd></div>
        <div class="rounded-xl border border-slate-200 bg-white p-3"><dt class="text-xs text-slate-500">{{ __('invoices.fields.document') }}</dt><dd class="mt-1 text-sm">@if ($invoice->document)<a class="text-brand-600 hover:underline" href="{{ route('documents.download', $invoice->document) }}">{{ $invoice->document->title }}</a>@else — @endif</dd></div>
    </dl>

    @if ($invoice->status_reason)
        <div class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700">{{ $invoice->status->label() }}: {{ $invoice->status_reason }} @if ($invoice->status_changed_at) · {{ $time->format($invoice->status_changed_at) }} @endif</div>
    @endif

    <x-card :title="__('invoices.lines_title')">
        @if ($invoice->lines->isEmpty())
            <p class="text-sm text-slate-500">{{ __('invoices.no_lines') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th class="px-2 py-2.5">{{ __('invoices.fields.description') }}</th><th class="px-2 py-2.5">{{ __('invoices.fields.quantity') }}</th><th class="px-2 py-2.5 text-right">{{ __('invoices.fields.unit_price') }}</th><th class="px-2 py-2.5 text-right">{{ __('invoices.fields.amount') }}</th><th class="px-2 py-2.5"></th></tr></thead>
                    <tbody>
                        @foreach ($invoice->lines as $line)
                            <tr class="border-t border-slate-100" data-invoice-line="{{ $line->category->value }}">
                                <td class="px-2 py-2.5"><span class="font-medium">{{ $line->description }}</span><br><span class="text-xs text-slate-500">{{ $line->category->label() }}@if ($line->basis) · {{ __('invoices.bases.'.$line->basis) }}@endif</span></td>
                                <td class="whitespace-nowrap px-2 py-1">{{ $line->quantity() ? $quantities->format($line->quantity(), scale: 3) : '—' }}</td>
                                <td class="whitespace-nowrap px-2 py-1 text-right">{{ $line->unit_price !== null ? rtrim(rtrim($line->unit_price, '0'), '.').' '.$invoice->currency.($line->unit ? '/'.$line->unit : '') : '—' }}</td>
                                <td class="whitespace-nowrap px-2 py-1 text-right font-medium">{{ $line->money()->format() }}</td>
                                <td class="px-2 py-2.5 text-right">
                                    @if ($canManage && $invoice->status->isEditable())
                                        <form method="POST" action="{{ route('invoice-lines.destroy', $line) }}">
                                            @csrf
                                            @method('DELETE')
                                            <x-button variant="secondary" data-delete-line>{{ __('ui.delete') }}</x-button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @if ($canManage && $invoice->status->isEditable())
            <form method="POST" action="{{ route('invoices.lines.store', $invoice) }}" class="mt-4 space-y-3 border-t border-slate-100 pt-4">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <x-select name="category" :label="__('invoices.fields.category')" :options="$categories" selected="other" />
                    <x-input name="amount" inputmode="decimal" :label="__('invoices.fields.amount').' ('.$invoice->currency.')'" required />
                    <x-input name="quantity" inputmode="decimal" :label="__('invoices.fields.quantity')" optional />
                    <x-select name="quantity_unit" :label="__('quantities.fields.unit')" :options="$units" :placeholder="__('ui.none')" />
                </div>
                <x-input name="description" :label="__('invoices.fields.description')" :hint="__('invoices.hints.adjustment')" required />
                <x-button variant="secondary">{{ __('invoices.add_line') }}</x-button>
            </form>
        @endif
    </x-card>

    @if ($check['comparisons'] !== [])
        <x-card :title="__('invoices.check.title')" :description="__('invoices.check.help', ['pct' => $check['tolerance_pct']])">
            @if ($check['overbilled'])
                <p class="rounded-lg bg-amber-50 p-3 text-sm text-amber-900" data-overbilled>
                    {{ __('invoices.check.overbilled') }}
                    @can('create', [App\Models\CaseFile::class, $invoice->operation])
                        <a href="{{ route('cases.create', ['invoice' => $invoice->ulid]) }}" class="font-semibold underline" data-open-case>{{ __('invoices.check.open_case') }}</a>
                    @endcan
                </p>
            @endif
            <div class="overflow-x-auto">
                <table class="mt-3 w-full min-w-[34rem] text-sm">
                    <thead class="border-b border-slate-200 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="py-2 pr-3">{{ __('invoices.fields.category') }}</th>
                            <th class="py-2 pr-3 text-right">{{ __('invoices.check.billed') }}</th>
                            <th class="py-2 pr-3 text-right">{{ __('invoices.check.expected') }}</th>
                            <th class="py-2 pr-3 text-right">{{ __('invoices.check.variance') }}</th>
                            <th class="py-2">{{ __('invoices.check.basis') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($check['comparisons'] as $comparison)
                            <tr data-comparison="{{ $comparison->category->value }}">
                                <td class="py-2 pr-3 font-medium text-slate-800">{{ $comparison->category->label() }}</td>
                                <td class="py-2 pr-3 text-right tabular-nums">{{ $comparison->billed->format() }}</td>
                                <td class="py-2 pr-3 text-right tabular-nums text-slate-600">{{ $comparison->expected?->format() ?? '—' }}</td>
                                <td @class(['py-2 pr-3 text-right tabular-nums', 'font-semibold text-red-700' => $comparison->isOverbilled(), 'text-slate-500' => ! $comparison->isOverbilled()])>
                                    @if ($comparison->variance === null)
                                        —
                                    @else
                                        {{ $comparison->variance->format() }}
                                        @if ($comparison->variancePct !== null)<span class="block text-xs font-normal">{{ __('invoices.check.pct', ['pct' => $comparison->variancePct->toString()]) }}</span>@endif
                                    @endif
                                </td>
                                <td class="py-2 text-xs text-slate-500">
                                    {{ __('invoices.check.bases.'.$comparison->basis) }}
                                    @if ($comparison->withinTolerance !== null)
                                        <span @class(['block font-medium', 'text-red-700' => $comparison->isOverbilled(), 'text-emerald-700' => $comparison->withinTolerance])>{{ $comparison->isOverbilled() ? __('invoices.check.over') : ($comparison->withinTolerance ? __('invoices.check.within') : __('invoices.check.under')) }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    @endif

    @if (($canManage || $canApprove) && $invoice->status->targetsFor($invoice->direction) !== [])
        <x-card :title="__('invoices.workflow_title')">
            <div class="flex flex-wrap gap-2" x-data="{ target: null }">
                @foreach ($invoice->status->targetsFor($invoice->direction) as $target)
                    @php
                        $allowed = in_array($target, [InvoiceStatus::Approved, InvoiceStatus::Rejected], true) ? $canApprove : $canManage;
                    @endphp
                    @if ($allowed)
                        <x-button type="button" variant="secondary" @click="target = '{{ $target->value }}'" data-target="{{ $target->value }}">{{ __('invoices.actions.'.$target->value) }}</x-button>
                    @endif
                @endforeach
                <form x-cloak x-show="target" method="POST" action="{{ route('invoices.transition', $invoice) }}" class="flex w-full flex-col gap-2 border-t border-slate-100 pt-2 sm:flex-row sm:items-end">
                    @csrf
                    <input type="hidden" name="status" :value="target">
                    <div class="flex-1"><x-input id="invoice-reason" name="reason" :label="__('invoices.fields.reason')" :hint="__('invoices.hints.reason')" /></div>
                    <x-button data-confirm-transition>{{ __('ui.save') }}</x-button>
                </form>
            </div>
        </x-card>
    @endif

    @if ($invoice->notes)
        <x-card><p class="whitespace-pre-line text-sm text-slate-700">{{ $invoice->notes }}</p></x-card>
    @endif
</x-layouts.app>
