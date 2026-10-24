@php
    use App\Domain\Import\Enums\ImportStatus;
    $operation = $batch->operation;
    $status = $batch->status;
    $field = 'mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 sm:text-sm';
    $time = app(App\Domain\Time\Services\DisplayTime::class);
    $showMapping = $status === ImportStatus::Uploaded || ($status === ImportStatus::Validated && ($errors->any() || request()->boolean('remap')));
    $mapping = $batch->mapping ?? [];
    $options = $batch->options ?? [];
@endphp
<x-layouts.app :title="__('imports.batch_title', ['file' => $batch->document->original_filename])">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('operations.trips.imports.create', $operation) }}" class="inline-flex min-h-11 items-center text-sm text-brand-600 hover:underline">← {{ __('imports.title') }} · {{ $operation->reference }}</a>
        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700" data-import-status="{{ $status->value }}">{{ $status->label() }}</span>
    </div>
    <p class="text-sm text-slate-600">{{ $batch->document->original_filename }} · {{ __('imports.uploaded_by', ['name' => $batch->createdBy?->name ?? '—', 'time' => $time->format($batch->created_at ?? now())]) }}</p>

    @foreach (['file', 'batch', 'mapping', 'unit', 'date_format', 'vessel'] as $key)
        @error($key)<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror
    @endforeach

    @if ($status !== ImportStatus::Uploaded)
        <dl class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
            @foreach (array_filter([
                'total' => $batch->total_rows, 'valid' => $batch->valid_rows, 'warning' => $batch->warning_rows, 'invalid' => $batch->invalid_rows, 'duplicate' => $batch->duplicate_rows,
                'imported' => $status === ImportStatus::Completed ? $batch->imported_rows : null, 'failed' => $status === ImportStatus::Completed ? $batch->failed_rows : null,
            ], fn ($v) => $v !== null) as $key => $count)
                <div class="rounded-xl border border-slate-200 bg-white p-3" data-count="{{ $key }}"><dt class="text-xs text-slate-500">{{ __('imports.counts.'.$key) }}</dt><dd class="mt-1 text-xl font-semibold">{{ number_format($count, 0, ',', '.') }}</dd></div>
            @endforeach
        </dl>
    @endif

    @if ($status->isRunning())
        <div x-data x-init="setTimeout(() => window.location.reload(), 3000)" role="status" class="rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">{{ __('imports.result.running') }}</div>
    @elseif ($status === ImportStatus::Completed)
        <div role="status" class="flex flex-wrap items-center justify-between gap-2 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-900">
            <span>{{ __('imports.result.completed', ['time' => $time->format($batch->completed_at ?? now())]) }}</span>
            <x-button variant="secondary" :href="route('operations.trips.index', $operation)">{{ __('imports.result.open_trips') }}</x-button>
        </div>
    @elseif ($status === ImportStatus::Failed)
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ __('imports.result.failed', ['reason' => $batch->failure ?? '—']) }}</div>
    @endif

    @if ($showMapping)
        <x-card :title="__('imports.mapping.title')" :description="__('imports.mapping.help')">
            <form method="POST" action="{{ route('trip-imports.validate', $batch) }}" class="space-y-4">
                @csrf
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($fields as $f)
                        @php
                            $current = old('mapping.'.$f->value, $mapping[$f->value] ?? '');
                        @endphp
                        <div>
                            <label for="map-{{ $f->value }}" class="block text-sm font-medium text-slate-700">{{ $f->label() }} @if ($f->isRequired())<span class="font-normal text-red-700">({{ __('imports.required') }})</span>@endif</label>
                            <select id="map-{{ $f->value }}" name="mapping[{{ $f->value }}]" class="{{ $field }}">
                                <option value="">{{ __('imports.not_mapped') }}</option>
                                @foreach ($batch->headers as $index => $header)
                                    <option value="{{ $index }}" @selected((string) $current === (string) $index)>{{ $header }}</option>
                                @endforeach
                            </select>
                            @error('mapping.'.$f->value)<p class="mt-1 text-sm text-red-600">{{ $message }}</p>@enderror
                        </div>
                    @endforeach
                </div>
                <div class="grid gap-3 sm:grid-cols-3">
                    @if (count($vessels) > 1)
                        <x-select name="vessel" :label="__('trips.fields.vessel')" :options="$vessels" :selected="$options['vessel'] ?? null" :placeholder="''" :hint="__('imports.mapping.vessel_help')" required />
                    @endif
                    <x-select name="unit" :label="__('imports.mapping.unit')" :options="$units" :selected="$options['unit'] ?? null" />
                    <x-select name="date_format" :label="__('imports.mapping.date_format')" :options="$dateFormats" :selected="$options['date_format'] ?? null" />
                    <x-select name="decimal_separator" :label="__('imports.mapping.decimal_separator')" :options="['.' => __('imports.mapping.decimal_point'), ',' => __('imports.mapping.decimal_comma')]" :selected="$options['decimal_separator'] ?? '.'" />
                </div>
                <x-button class="w-full sm:w-auto">{{ __('imports.mapping.submit') }}</x-button>
            </form>

            <h3 class="mt-6 text-sm font-semibold text-slate-700">{{ __('imports.mapping.sample') }}</h3>
            <div class="mt-2 overflow-x-auto">
                <table class="min-w-full text-left text-xs">
                    <thead><tr>@foreach ($batch->headers as $header)<th class="whitespace-nowrap border-b border-slate-200 px-2 py-1 font-semibold">{{ $header }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($batch->sample as $row)
                            <tr>@foreach ($batch->headers as $index => $header)<td class="whitespace-nowrap border-b border-slate-100 px-2 py-1">{{ $row[$index] ?? '' }}</td>@endforeach</tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    @endif

    @if ($status !== ImportStatus::Uploaded)
        <x-card :title="__('imports.preview.title')" :description="$status === ImportStatus::Validated ? __('imports.preview.help') : null">
            <div class="flex flex-wrap gap-2">
                @if ($status === ImportStatus::Validated && $batch->valid_rows > 0)
                    <form method="POST" action="{{ route('trip-imports.commit', $batch) }}">
                        @csrf
                        <x-button data-commit>{{ __('imports.preview.commit', ['count' => $batch->valid_rows]) }}</x-button>
                    </form>
                @endif
                @if ($batch->invalid_rows + $batch->duplicate_rows + $batch->failed_rows > 0)
                    <x-button variant="secondary" :href="route('trip-imports.errors', $batch)">{{ __('imports.preview.report') }}</x-button>
                @endif
                @if ($status === ImportStatus::Validated && ! $showMapping)
                    <x-button variant="secondary" :href="route('trip-imports.show', ['batch' => $batch, 'remap' => 1])">{{ __('imports.preview.remap') }}</x-button>
                @endif
            </div>

            <nav class="mt-4 flex flex-wrap gap-2 text-sm">
                <a href="{{ route('trip-imports.show', $batch) }}" @class(['rounded-full px-3 py-1', 'bg-brand-600 text-white' => $rowFilter === null, 'bg-slate-100' => $rowFilter !== null])>{{ __('imports.preview.all_rows') }}</a>
                @foreach (App\Domain\Import\Enums\ImportRowStatus::cases() as $rs)
                    <a href="{{ route('trip-imports.show', ['batch' => $batch, 'rows' => $rs->value]) }}" @class(['rounded-full px-3 py-1', 'bg-brand-600 text-white' => $rowFilter === $rs, 'bg-slate-100' => $rowFilter !== $rs])>{{ $rs->label() }}</a>
                @endforeach
            </nav>

            <div class="mt-3 overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-2 py-2.5">{{ __('imports.report.row') }}</th>
                            <th class="px-2 py-2.5">{{ __('imports.report.status') }}</th>
                            <th class="px-2 py-2.5">{{ __('imports.fields.vehicle') }}</th>
                            <th class="px-2 py-2.5">{{ __('imports.fields.port_measured_at') }}</th>
                            <th class="px-2 py-2.5">{{ __('trips.port') }}</th>
                            <th class="px-2 py-2.5">{{ __('trips.destination') }}</th>
                            <th class="px-2 py-2.5">{{ __('imports.report.problems') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($rows as $row)
                            <tr class="border-t border-slate-100 align-top" data-row-status="{{ $row->status->value }}">
                                <td class="px-2 py-2.5 text-slate-500">{{ $row->row_number }}</td>
                                <td class="px-2 py-2.5"><span @class(['rounded px-1.5 text-xs', 'bg-emerald-50 text-emerald-800' => in_array($row->status->value, ['valid', 'imported']), 'bg-red-50 text-red-800' => in_array($row->status->value, ['invalid', 'failed']), 'bg-slate-100 text-slate-700' => $row->status->value === 'duplicate'])>{{ $row->status->label() }}</span></td>
                                <td class="whitespace-nowrap px-2 py-1 font-mono">{{ $row->data['vehicle'] ?? '—' }}</td>
                                <td class="whitespace-nowrap px-2 py-1">{{ isset($row->data['port_measured_at']) ? Carbon\CarbonImmutable::parse($row->data['port_measured_at'], 'UTC')->setTimezone($operation->dischargePort->zone())->format('d.m.Y H:i') : '—' }}</td>
                                <td class="whitespace-nowrap px-2 py-1">{{ $row->data['port_net'] ?? (isset($row->data['port_gross'], $row->data['port_tare']) ? $row->data['port_gross'].' − '.$row->data['port_tare'] : '—') }}</td>
                                <td class="whitespace-nowrap px-2 py-1">{{ $row->data['dest_net'] ?? (isset($row->data['dest_gross'], $row->data['dest_tare']) ? $row->data['dest_gross'].' − '.$row->data['dest_tare'] : '—') }}</td>
                                <td class="px-2 py-2.5 text-xs">
                                    @foreach ($row->errors ?? [] as $e)<p class="text-red-700">{{ $e }}</p>@endforeach
                                    @foreach ($row->warnings ?? [] as $w)<p class="text-amber-800">{{ $w }}</p>@endforeach
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $rows->links(null, ['inline' => true]) }}
        </x-card>
    @endif
</x-layouts.app>
