{{-- Who pays what on this operation under its contracts, held against the costs recorded. $responsibility is a
     list of ResponsibilityLine. --}}
@php
    $tone = [
        'ok' => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        'missing' => 'bg-red-50 text-red-700 ring-red-200',
        'unexpected' => 'bg-amber-50 text-amber-800 ring-amber-200',
        'advisable' => 'bg-sky-50 text-sky-700 ring-sky-200',
        'pending' => 'bg-violet-50 text-violet-700 ring-violet-200',
        'unknown' => 'bg-slate-100 text-slate-600 ring-slate-200',
    ];
    $payerTone = ['us' => 'text-brand-700', 'counterparty' => 'text-slate-600', 'unknown' => 'text-slate-400'];
@endphp
<x-card :title="__('finance.responsibility.title')" :description="__('finance.responsibility.help')" id="cost-responsibility" data-cost-responsibility>
    <div class="-mx-2 overflow-x-auto">
        <table class="w-full min-w-[40rem] text-left text-sm">
            <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">
                <tr>
                    <th class="px-2 py-2.5">{{ __('finance.responsibility.columns.element') }}</th>
                    <th class="px-2 py-2.5">{{ __('finance.responsibility.columns.payer') }}</th>
                    <th class="px-2 py-2.5">{{ __('finance.responsibility.columns.basis') }}</th>
                    <th class="px-2 py-2.5 text-right">{{ __('finance.responsibility.columns.status') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach ($responsibility as $line)
                    <tr data-responsibility="{{ $line->element }}" data-status="{{ $line->status }}">
                        <td class="px-2 py-3 font-medium text-slate-900">{{ __('finance.responsibility.elements.'.$line->element) }}</td>
                        <td class="px-2 py-3"><span class="font-semibold {{ $payerTone[$line->payer] }}">{{ __('finance.responsibility.payers.'.$line->payer) }}</span></td>
                        <td class="px-2 py-3 text-slate-600">
                            {{ __('finance.responsibility.reasons.'.$line->reasonKey, $line->because) }}
                            @if (in_array($line->status, ['missing', 'unexpected', 'advisable', 'pending', 'unknown'], true))
                                <span class="mt-0.5 block text-xs text-slate-500">{{ __('finance.responsibility.status_help.'.$line->status) }}</span>
                            @endif
                        </td>
                        <td class="px-2 py-3 text-right">
                            <span class="inline-flex whitespace-nowrap rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $tone[$line->status] }}">{{ __('finance.responsibility.statuses.'.$line->status) }}</span>
                            <span class="mt-1 block whitespace-nowrap text-xs text-slate-400">{{ trans_choice('finance.responsibility.recorded', $line->recorded, ['count' => $line->recorded]) }}</span>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</x-card>
