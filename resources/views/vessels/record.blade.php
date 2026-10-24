@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
{{-- Vessel record: $record (VesselRecord) --}}
<x-card :title="__('vessels.record.title')" :description="__('vessels.record.help')">
    @if (! $record->hasVoyages())
        <p class="text-sm text-slate-500" data-no-voyages>{{ __('vessels.record.none') }}</p>
    @else
        <dl class="grid grid-cols-2 gap-4 lg:grid-cols-4">
            <div>
                <dt class="text-xs text-slate-500">{{ __('vessels.record.voyages') }}</dt>
                <dd class="mt-1 text-xl font-semibold tabular-nums" data-record-voyages>{{ $record->voyageCount }}</dd>
                <dd class="text-xs text-slate-500">{{ __('vessels.record.active', ['count' => $record->activeCount]) }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">{{ __('vessels.record.carried') }}</dt>
                <dd class="mt-1 text-xl font-semibold tabular-nums" data-record-carried>{{ $record->cargoCarried ? $quantities->format($record->cargoCarried) : '—' }}</dd>
                <dd class="text-xs text-slate-500">{{ $record->averagePerDay ? __('vessels.record.per_day', ['rate' => $quantities->format($record->averagePerDay)]) : __('vessels.record.no_rate') }}</dd>
            </div>
            <div>
                <dt class="text-xs text-slate-500">{{ __('vessels.record.exceptions') }}</dt>
                <dd @class(['mt-1 text-xl font-semibold tabular-nums', 'text-amber-800' => $record->openExceptions > 0]) data-record-exceptions>{{ $record->openExceptions }}</dd>
                <dd class="text-xs text-slate-500">{{ $record->cleanShare() !== null ? __('vessels.record.clean', ['pct' => $record->cleanShare()->toString()]) : '' }}</dd>
            </div>
            @if ($record->showsMoney)
                <div>
                    <dt class="text-xs text-slate-500">{{ __('vessels.record.laytime_net') }}</dt>
                    <dd @class(['mt-1 text-xl font-semibold tabular-nums', 'text-red-700' => ! $record->laytimeNet()->isZero() && ! $record->laytimeNet()->isNegative()]) data-record-laytime>{{ $record->laytimeNet()->format() }}</dd>
                    <dd class="text-xs text-slate-500">{{ __('vessels.record.laytime_split', ['demurrage' => $record->demurrage->format(), 'despatch' => $record->despatch->format()]) }}</dd>
                </div>
            @else
                <div>
                    <dt class="text-xs text-slate-500">{{ __('vessels.record.claims') }}</dt>
                    <dd class="mt-1 text-xl font-semibold tabular-nums" data-record-claims>{{ $record->openClaims }}</dd>
                </div>
            @endif
        </dl>

        @if ($record->showsMoney)
            <dl class="mt-4 grid grid-cols-2 gap-4 lg:grid-cols-4">
                <div>
                    <dt class="text-xs text-slate-500">{{ __('vessels.record.claims') }}</dt>
                    <dd class="mt-1 text-lg font-semibold tabular-nums" data-record-claims>{{ $record->openClaims }}</dd>
                    <dd class="text-xs text-slate-500">{{ __('vessels.record.claimed', ['amount' => $record->claimed->format()]) }}</dd>
                </div>
                <div class="col-span-2">
                    <dt class="text-xs text-slate-500">{{ __('vessels.record.result') }}</dt>
                    <dd @class(['mt-1 text-lg font-semibold tabular-nums', 'text-red-700' => $record->result->isNegative()]) data-record-result>{{ $record->result->format() }}</dd>
                    <dd class="text-xs text-slate-500">{{ __('vessels.record.result_help') }}</dd>
                </div>
            </dl>
        @endif

        <div class="mt-5 overflow-x-auto">
            <table class="w-full min-w-[34rem] text-left text-sm">
                <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-2 py-2.5">{{ __('vessels.record.voyage') }}</th>
                        <th class="px-2 py-2.5">{{ __('operations.fields.status') }}</th>
                        <th class="px-2 py-2.5 text-right">{{ __('vessels.record.quantity') }}</th>
                        <th class="px-2 py-2.5 text-right">{{ __('vessels.record.rate') }}</th>
                        @if ($record->showsMoney)<th class="px-2 py-2.5 text-right">{{ __('vessels.record.laytime') }}</th>@endif
                        <th class="px-2 py-2.5 text-right">{{ __('vessels.record.exceptions') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($record->voyages as $voyage)
                        <tr data-voyage="{{ $voyage['reference'] }}">
                            <td class="px-2 py-2.5">
                                <a href="{{ route('operations.show', $voyage['ulid']) }}" class="font-medium text-brand-600 hover:underline">{{ $voyage['reference'] }}</a>
                                <span class="block text-xs text-slate-500">{{ $voyage['route'] }} · {{ $voyage['cargo'] }}@if ($voyage['shared']) · <span data-voyage-shared>{{ __('vessels.record.shared') }}</span>@endif</span>
                            </td>
                            <td class="whitespace-nowrap px-2 py-1 text-slate-600">{{ $voyage['statusLabel'] }}</td>
                            <td class="whitespace-nowrap px-2 py-1 text-right tabular-nums">{{ $voyage['quantity'] ? $quantities->format($voyage['quantity']) : '—' }}</td>
                            <td class="whitespace-nowrap px-2 py-1 text-right tabular-nums">{{ $voyage['perDay'] ? $quantities->format($voyage['perDay']) : '—' }}</td>
                            @if ($record->showsMoney)
                                <td class="whitespace-nowrap px-2 py-1 text-right tabular-nums">
                                    @if ($voyage['demurrage'])
                                        <span class="text-red-700">{{ $voyage['demurrage']->format() }}</span>
                                    @elseif ($voyage['despatch'])
                                        <span class="text-emerald-700">{{ $voyage['despatch']->format() }}</span>
                                    @else
                                        —
                                    @endif
                                </td>
                            @endif
                            <td @class(['whitespace-nowrap px-2 py-1 text-right tabular-nums', 'font-medium text-amber-800' => $voyage['exceptions'] > 0])>{{ $voyage['exceptions'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($record->gaps !== [])
            <ul class="mt-3 list-inside list-disc text-xs text-amber-800" data-record-gaps>
                @foreach ($record->gaps as $gap)<li>{{ __($gap, ['count' => 25]) }}</li>@endforeach
            </ul>
        @endif
    @endif
</x-card>
