@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
@inject('moisture', 'App\Domain\Reconciliation\Services\MoistureNormalizer')
@php
    $field = 'mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 sm:text-sm';
    $confidenceOptions = collect(App\Domain\Reconciliation\Enums\VesselFigureKind::allowedConfidence())->mapWithKeys(fn ($c) => [$c->value => $c->label()])->all();
    $governed = $operation->commodity->moisture_governed;
    $defaultUnit = $quantities->preferredUnit($operation->commodity->primary_measure->dimension())->value;
    $moistureInput = $governed;
@endphp
<x-layouts.app :title="__('quantities.title').' · '.$operation->reference">
    <x-operation-nav :operation="$operation" current="quantities" />

    <div>
        <p class="text-sm text-slate-600">{{ __('quantities.subtitle', ['commodity' => $operation->commodity->name, 'load' => $operation->loadPort->name, 'discharge' => $operation->dischargePort->name]) }}</p>
    </div>

    @foreach (['quantity', 'unit', 'measured_at', 'moisture_pct', 'surveyor', 'source_document', 'confidence', 'reason', 'measurement', 'kind', 'vessel'] as $key)
        @error($key)<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror
    @endforeach

    <div class="grid gap-4 lg:grid-cols-2">
        @foreach ($kinds as $kind)
            @php
                $figures = $byKind[$kind->value];
            @endphp
            @php
                $port = $operation->portFor($kind->side());
            @endphp
            <x-card :title="$kind->label()" :description="$port->name.' · '.$port->timezone">
                @if ($figures->isEmpty())
                    <p class="text-sm text-slate-500" data-empty-kind="{{ $kind->value }}">{{ __('quantities.none') }}</p>
                @else
                    <ul class="divide-y divide-slate-100">
                        @foreach ($figures as $figure)
                            @php
                                $current = $figure->superseded_at === null;
                            @endphp
                            <li class="py-2 text-sm" x-data="{ correcting: false }" data-figure="{{ $kind->value }}" data-current="{{ $current ? '1' : '0' }}">
                                <div class="flex flex-wrap items-baseline justify-between gap-2">
                                    <p @class(['font-semibold text-slate-900', 'line-through text-slate-400' => ! $current])>
                                        {{ $quantities->format($figure->quantity(), scale: 3) }}
                                        @if ($figure->moisture_pct !== null)
                                            <span class="font-normal text-slate-600">· {{ __('quantities.moisture_value', ['pct' => rtrim(rtrim($figure->moisture_pct, '0'), '.')]) }}
                                                · {{ __('quantities.dry', ['quantity' => $quantities->format($moisture->dry($figure->quantity(), $figure->moisture_pct), scale: 3)]) }}</span>
                                        @endif
                                    </p>
                                    <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ $figure->confidence->label() }}</span>
                                </div>
                                <p class="text-xs text-slate-500">
                                    @if ($figure->operationVessel && count($vessels) > 1)<span class="font-medium text-slate-700" data-figure-vessel="{{ $figure->operationVessel->vessel->ulid }}">{{ $figure->operationVessel->vessel->name }}</span> · @endif
                                    {{ $figure->measured_at->setTimezone($port->zone())->format('d.m.Y H:i') }}
                                    @if ($figure->damaged_base !== null) · {{ __('quantities.damaged_value', ['count' => (int) $figure->damaged_base]) }} @endif
                                    · {{ __('quantities.as_captured', ['value' => rtrim(rtrim($figure->original_value, '0'), '.'), 'unit' => $figure->original_unit]) }}
                                    @if ($figure->surveyor) · {{ __('quantities.by_surveyor', ['name' => $figure->surveyor->name]) }} @endif
                                    @if ($figure->ticket_number) · {{ __('quantities.reference_value', ['reference' => $figure->ticket_number]) }} @endif
                                    @if ($figure->sourceDocument) · <a class="text-brand-600 hover:underline" href="{{ route('documents.download', $figure->sourceDocument) }}">{{ $figure->sourceDocument->title }}</a> @endif
                                    · {{ $figure->recordedBy?->name }}
                                </p>
                                @if ($figure->notes)<p class="text-xs text-slate-600">{{ $figure->notes }}</p>@endif
                                @if (! $current)<p class="text-xs text-slate-500">{{ __('trips.superseded', ['reason' => $figure->supersede_reason]) }}</p>@endif

                                @if ($current)
                                    @can('recordVesselFigure', [App\Models\MeasurementEvent::class, $operation])
                                        <button type="button" class="mt-1 min-h-11 text-xs text-brand-600" @click="correcting = !correcting">{{ __('quantities.correct') }}</button>
                                        <form x-cloak x-show="correcting" method="POST" action="{{ route('vessel-figures.correct', $figure) }}" class="mt-2 grid gap-2 border-t border-slate-100 pt-2 sm:grid-cols-2">
                                            @csrf
                                            <input type="hidden" name="kind" value="{{ $kind->value }}">
                                            @if ($figure->operationVessel)<input type="hidden" name="vessel" value="{{ $figure->operationVessel->ulid }}">@endif
                                            <input type="hidden" name="confidence" value="{{ $figure->confidence->value }}">
                                            <input type="hidden" name="measured_at" value="{{ $figure->measured_at->setTimezone($port->zone())->format('Y-m-d\TH:i') }}">
                                            @if ($figure->surveyor)<input type="hidden" name="surveyor" value="{{ $figure->surveyor->ulid }}">@endif
                                            @if ($figure->sourceDocument)<input type="hidden" name="source_document" value="{{ $figure->sourceDocument->ulid }}">@endif
                                            <input type="hidden" name="reference" value="{{ $figure->ticket_number }}">
                                            <x-input :id="'cq-'.$figure->ulid" name="quantity" inputmode="decimal" :label="__('quantities.fields.quantity')" :value="rtrim(rtrim($figure->original_value, '0'), '.')" required />
                                            <x-select :id="'cu-'.$figure->ulid" name="unit" :label="__('quantities.fields.unit')" :options="$units" :selected="$figure->original_unit" />
                                            @if ($governed)
                                                <x-input :id="'cm-'.$figure->ulid" name="moisture_pct" inputmode="decimal" :label="__('quantities.fields.moisture_pct')" :value="$figure->moisture_pct !== null ? rtrim(rtrim($figure->moisture_pct, '0'), '.') : null" optional />
                                            @endif
                                            @if ($kind->isTally())
                                                <x-input :id="'cd-'.$figure->ulid" name="damaged" inputmode="numeric" :label="__('quantities.fields.damaged')" :value="$figure->damaged_base !== null ? (string) (int) $figure->damaged_base : null" optional />
                                            @endif
                                            <x-input :id="'cr-'.$figure->ulid" name="reason" :label="__('trips.fields.reason')" required minlength="5" />
                                            <div class="sm:col-span-2"><x-button>{{ __('ui.save') }}</x-button></div>
                                        </form>
                                    @endcan
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        @endforeach
    </div>

    {{-- The port's own count of what has come off the ship: the measure of the discharge whoever trucks the cargo. --}}
    <x-card :title="__('quantities.reports.title')" :description="__('quantities.reports.help')" id="discharge-reports" data-discharge-reports>
        <div class="mb-4 flex flex-wrap items-center gap-2">
            <span class="rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-700 ring-1 ring-inset ring-brand-200">{{ __('operations.logistics.title') }}: {{ $logistics->label() }}</span>
            <span class="text-xs text-slate-500">{{ $logistics->description() }}</span>
        </div>

        @foreach (['report_cumulative', 'report_unit', 'report_reported_at', 'report_source', 'report_vessel', 'report_document', 'report_remarks', 'report_reason', 'report_report', 'reason'] as $key)
            @error($key)<div role="alert" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror
        @endforeach

        @if ($reports->isEmpty())
            <p class="text-sm text-slate-500">{{ __('quantities.reports.none') }}</p>
        @else
            @php
                $zone = $operation->dischargePort->zone();
                $standing = $reports->whereNull('voided_at')->sortBy('reported_at')->values();
                $previous = [];
                $delta = [];
                foreach ($standing as $row) {
                    $key = $row->operation_vessel_id ?? 0;
                    $delta[$row->id] = isset($previous[$key]) ? $row->cumulative()->minus($previous[$key]->cumulative()) : null;
                    $previous[$key] = $row;
                }
            @endphp
            <div class="-mx-2 overflow-x-auto">
                <table class="w-full min-w-[36rem] text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-2 py-2.5">{{ __('quantities.reports.columns.reported_at') }}</th>
                            @if (count($vessels) > 1)<th class="px-2 py-2.5">{{ __('quantities.reports.fields.vessel') }}</th>@endif
                            <th class="px-2 py-2.5 text-right">{{ __('quantities.reports.columns.cumulative') }}</th>
                            <th class="px-2 py-2.5 text-right">{{ __('quantities.reports.columns.since_previous') }}</th>
                            <th class="px-2 py-2.5">{{ __('quantities.reports.columns.source') }}</th>
                            <th class="px-2 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($reports as $report)
                            <tr @class(['opacity-50' => $report->voided_at !== null]) data-discharge-report>
                                <td class="whitespace-nowrap px-2 py-2.5">{{ $report->reported_at->setTimezone($zone)->format('d.m.Y H:i') }}</td>
                                @if (count($vessels) > 1)<td class="px-2 py-2.5">{{ $report->operationVessel?->vessel->name ?? '—' }}</td>@endif
                                <td @class(['whitespace-nowrap px-2 py-2.5 text-right font-semibold tabular-nums', 'line-through' => $report->voided_at !== null])>{{ $quantities->format($report->cumulative(), scale: 3) }}</td>
                                <td class="whitespace-nowrap px-2 py-2.5 text-right tabular-nums text-slate-600">{{ isset($delta[$report->id]) ? '+'.$quantities->format($delta[$report->id], scale: 3) : '—' }}</td>
                                <td class="px-2 py-2.5">
                                    {{ $report->source->label() }}
                                    <span class="block text-xs text-slate-500">{{ $report->confidence->label() }}@if ($report->sourceDocument) · {{ $report->sourceDocument->title }}@endif @if ($report->remarks) · {{ $report->remarks }}@endif</span>
                                    @if ($report->voided_at)<span class="block text-xs text-red-700">{{ __('quantities.reports.voided', ['reason' => $report->void_reason]) }}</span>@endif
                                </td>
                                <td class="px-2 py-2.5 text-right">
                                    @if ($report->voided_at === null)
                                        @can('recordVesselFigure', [App\Models\MeasurementEvent::class, $operation])
                                            <div x-data="{ open: false }">
                                                <button type="button" class="whitespace-nowrap text-xs font-medium text-red-700 hover:underline" @click="open = !open">{{ __('quantities.reports.void') }}</button>
                                                <form x-cloak x-show="open" method="POST" action="{{ route('discharge-reports.void', $report) }}" class="mt-2 flex gap-2">
                                                    @csrf
                                                    <input name="reason" required minlength="5" placeholder="{{ __('quantities.reports.void_reason') }}" class="{{ $field }} mt-0 min-w-48">
                                                    <x-button variant="danger">{{ __('quantities.reports.void') }}</x-button>
                                                </form>
                                            </div>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        @can('recordVesselFigure', [App\Models\MeasurementEvent::class, $operation])
            <form method="POST" action="{{ route('operations.discharge-reports.store', $operation) }}" class="mt-5 space-y-3 border-t border-slate-100 pt-5">
                @csrf
                <p class="text-sm font-semibold text-slate-900">{{ __('quantities.reports.record') }}</p>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    @if (count($vessels) > 1)
                        <x-select name="report_vessel" :label="__('quantities.reports.fields.vessel')" :options="$vessels" :selected="old('report_vessel')" :placeholder="''" required />
                    @endif
                    <x-input name="report_reported_at" type="datetime-local" :label="__('quantities.reports.fields.reported_at')" :value="old('report_reported_at')" required />
                    <div class="grid grid-cols-[1fr_8.5rem] gap-2">
                        <x-input name="report_cumulative" inputmode="decimal" :label="__('quantities.reports.fields.cumulative')" :value="old('report_cumulative')" required />
                        <x-select name="report_unit" :label="__('quantities.reports.fields.unit')" :options="$reportUnits" :selected="old('report_unit', $defaultUnit)" />
                    </div>
                    <x-select name="report_source" :label="__('quantities.reports.fields.source')" :options="$reportSources" :selected="old('report_source', 'agent')" />
                    <x-select name="report_document" :label="__('quantities.reports.fields.document')" :options="$documents" :placeholder="__('ui.none')" />
                </div>
                <x-input name="report_remarks" :label="__('quantities.reports.fields.remarks')" :value="old('report_remarks')" optional />
                <x-button class="w-full sm:w-auto">{{ __('quantities.reports.submit') }}</x-button>
            </form>
        @endcan
    </x-card>

    @can('recordVesselFigure', [App\Models\MeasurementEvent::class, $operation])
        <x-card :title="__('quantities.record')" :description="__('quantities.record_help')">
            <form method="POST" action="{{ route('operations.quantities.store', $operation) }}" class="space-y-3">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @if (count($vessels) > 1)
                        <x-select name="vessel" :label="__('quantities.fields.vessel')" :options="$vessels" :selected="old('vessel')" :placeholder="''" :hint="__('quantities.hints.vessel')" required />
                    @endif
                    <x-select name="kind" :label="__('quantities.fields.kind')" :options="collect($kinds)->mapWithKeys(fn ($k) => [$k->value => $k->label().' · '.$operation->portFor($k->side())->name])->all()" :selected="old('kind')" />
                    <x-input name="quantity" inputmode="decimal" :label="__('quantities.fields.quantity')" required />
                    <x-select name="unit" :label="__('quantities.fields.unit')" :options="$units" :selected="old('unit', $defaultUnit)" />
                    <x-input name="measured_at" type="datetime-local" :label="__('quantities.fields.measured_at')" :hint="__('quantities.hints.measured_at')" required />
                    <x-select name="confidence" :label="__('quantities.fields.confidence')" :options="$confidenceOptions" :selected="old('confidence', 'surveyor')" />
                    @if ($governed)
                        <x-input name="moisture_pct" inputmode="decimal" :label="__('quantities.fields.moisture_pct')" :hint="__('quantities.hints.moisture')" optional />
                    @endif
                    @if (in_array(App\Domain\Measurement\Enums\Dimension::Count, $operation->commodity->measuredDimensions(), true))
                        <x-input name="damaged" inputmode="numeric" :label="__('quantities.fields.damaged')" :hint="__('quantities.hints.damaged')" optional />
                    @endif
                    <x-select name="surveyor" :label="__('quantities.fields.surveyor')" :options="$surveyors" :placeholder="__('ui.none')" />
                    <x-select name="source_document" :label="__('quantities.fields.source_document')" :options="$documents" :placeholder="__('ui.none')" />
                    <x-input name="reference" :label="__('quantities.fields.reference')" optional />
                </div>
                <x-input name="notes" :label="__('quantities.fields.notes')" optional />
                <x-button class="w-full sm:w-auto">{{ __('quantities.submit') }}</x-button>
            </form>
        </x-card>
    @endcan
</x-layouts.app>
