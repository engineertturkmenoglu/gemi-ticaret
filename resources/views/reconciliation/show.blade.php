@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
@php
    use App\Support\Numbers\LocaleDecimalFormatter;
    $pct = fn ($value) => LocaleDecimalFormatter::number($value instanceof Brick\Math\BigDecimal ? $value : Brick\Math\BigDecimal::of((string) $value), 2, app()->getLocale()).' %';
    $signed = fn (App\Domain\Measurement\ValueObjects\Quantity $q) => ($q->base->isPositive() ? '+' : '').$quantities->format($q, scale: 3);
    $verdict = fn (?bool $within) => match ($within) {
        true => ['reconciliation.verdict.within', 'bg-emerald-50 text-emerald-800 border-emerald-200'],
        false => ['reconciliation.verdict.outside', 'bg-amber-50 text-amber-900 border-amber-300'],
        null => ['reconciliation.verdict.unknown', 'bg-slate-50 text-slate-700 border-slate-200'],
    };
    $time = app(App\Domain\Time\Services\DisplayTime::class);
@endphp
@php
    // The trips behind a figure are linked only for someone who may open them.
    $canTrips = auth()->user()?->can('viewAny', [App\Models\TransportLeg::class, $operation]) ?? false;
@endphp
<x-layouts.app :title="__('reconciliation.title').' · '.$operation->reference">
    <x-operation-nav :operation="$operation" current="reconciliation" />

    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <p class="text-sm text-slate-600">{{ __('reconciliation.subtitle', ['commodity' => $operation->commodity->name]) }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('viewVesselFigures', [App\Models\MeasurementEvent::class, $operation])
                <x-button variant="secondary" :href="route('operations.quantities.index', $operation)">{{ __('quantities.open') }}</x-button>
            @endcan
            @if ($result)
                @can('run', [App\Models\ReconciliationRun::class, $operation])
                    <form method="POST" action="{{ route('operations.reconciliation.run', $operation) }}">
                        @csrf
                        <x-button data-run>{{ __('reconciliation.run') }}</x-button>
                    </form>
                @endcan
            @endif
        </div>
    </div>

    @error('reconciliation')<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror

    @if ($unavailable)
        <x-card><p class="text-sm text-slate-600">{{ __('reconciliation.unavailable', ['strategy' => __('reconciliation.strategies.'.$unavailable->value)]) }}</p></x-card>
    @elseif (! $result)
        <x-card :title="__('reconciliation.missing_title')">
            <ul class="list-inside list-disc text-sm text-slate-700" data-missing>
                @foreach ($missing as $key)<li>{{ __('reconciliation.missing.'.$key) }}</li>@endforeach
            </ul>
        </x-card>
    @else
        @php
            [$verdictKey, $verdictClass] = $verdict($result->withinTolerance);
        @endphp
        @php
            $headline = $result->headline();
        @endphp
        <section class="rounded-xl border bg-white p-4 shadow-sm {{ $result->withinTolerance === false ? 'border-amber-300' : 'border-slate-200' }}" data-headline data-stage="{{ $result->stage->value }}">
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700 ring-1 ring-inset ring-brand-200">{{ $result->stage->label() }}</span>
                <span class="rounded-full border px-2 py-0.5 text-xs font-medium {{ $verdictClass }}" data-verdict>{{ __($verdictKey) }}</span>
                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ __('reconciliation.confidence_label') }}: {{ $result->confidence->label() }}</span>
                @if ($stale)<span class="rounded-full bg-sky-50 px-2 py-0.5 text-xs text-sky-900" data-stale>{{ __('reconciliation.stale') }}</span>@endif
            </div>
            <p class="mt-3 text-sm text-slate-600">{{ __('reconciliation.comparisons.'.($headline?->key ?? 'outturn_vs_bl')) }}@if ($headline) · {{ __('reconciliation.basis.'.$headline->basis) }}@endif</p>
            <dl class="mt-2 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <div><dt class="text-xs text-slate-500">{{ __('reconciliation.variance') }}</dt><dd @class(['text-2xl font-semibold', 'text-amber-700' => $result->isShortage()]) data-variance>{{ $signed($result->varianceAbs) }}</dd><dd class="text-sm text-slate-600">{{ $pct($result->variancePct) }}</dd></div>
                <div><dt class="text-xs text-slate-500">{{ __('reconciliation.reference') }}</dt><dd class="text-lg font-semibold">{{ $quantities->format($result->reference, scale: 3) }}</dd></div>
                <div><dt class="text-xs text-slate-500">{{ __('reconciliation.allowed_shortage') }}</dt><dd class="text-lg font-semibold">{{ $headline?->tolerance ? $quantities->format($headline->tolerance->allowedShortage, scale: 3) : '—' }}</dd>@if ($headline?->tolerance)<dd class="text-xs text-slate-500">{{ __('reconciliation.expected_loss', ['quantity' => $quantities->format($headline->tolerance->expectedLoss, scale: 3)]) }}</dd>@endif</div>
                <div><dt class="text-xs text-slate-500">{{ __('reconciliation.exposure') }}</dt><dd class="text-lg font-semibold" data-exposure>{{ $result->financialExposure?->format() ?? '—' }}</dd><dd class="text-xs text-slate-500">{{ __('reconciliation.exposure_help') }}</dd></div>
            </dl>
        </section>

        @if ($result->notes !== [])
            <div class="rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm text-slate-700" data-notes>
                <ul class="space-y-1">@foreach ($result->notes as $note)<li>ℹ {{ __('reconciliation.notes.'.$note) }}</li>@endforeach</ul>
            </div>
        @endif

        <x-card :title="__('reconciliation.chain_title')" :description="__('reconciliation.chain_help')">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-2 py-2.5">{{ __('reconciliation.link') }}</th>
                            <th class="px-2 py-2.5 text-right">{{ __('reconciliation.reference') }}</th>
                            <th class="px-2 py-2.5 text-right">{{ __('reconciliation.observed') }}</th>
                            <th class="px-2 py-2.5 text-right">{{ __('reconciliation.variance') }}</th>
                            <th class="px-2 py-2.5">{{ __('reconciliation.verdict_label') }}</th>
                            <th class="px-2 py-2.5">{{ __('reconciliation.confidence_label') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($result->comparisons as $comparison)
                            @php
                                [$vKey, $vClass] = $verdict($comparison->withinTolerance);
                            @endphp
                            <tr class="border-t border-slate-100 align-top" data-comparison="{{ $comparison->key }}">
                                <td class="px-2 py-2">
                                    <p class="font-medium text-slate-900">{{ __('reconciliation.comparisons.'.$comparison->key) }}</p>
                                    <p class="text-xs text-slate-500">{{ __('reconciliation.basis.'.$comparison->basis) }}
                                        @if (isset($comparison->meta['delivered_legs'])) · {{ __('reconciliation.legs_meta', ['delivered' => $comparison->meta['delivered_legs'], 'legs' => $comparison->meta['legs']]) }}@endif
                                        @if (($comparison->meta['legs_out_of_tolerance'] ?? '') !== '') · {{ __('reconciliation.legs_out', ['count' => $comparison->meta['legs_out_of_tolerance']]) }}@endif
                                        @if (! empty($comparison->meta['damaged'])) · {{ __('reconciliation.damaged_meta', ['count' => $comparison->meta['damaged']]) }}@endif
                                    </p>
                                </td>
                                <td class="whitespace-nowrap px-2 py-2 text-right">{{ $quantities->format($comparison->reference, scale: 3) }}</td>
                                <td class="whitespace-nowrap px-2 py-2 text-right">{{ $quantities->format($comparison->observed, scale: 3) }}</td>
                                <td @class(['whitespace-nowrap px-2 py-2 text-right', 'text-amber-700' => $comparison->variance->base->isNegative()])>{{ $signed($comparison->variance) }}<br><span class="text-xs">{{ $pct($comparison->variancePct) }}</span></td>
                                <td class="px-2 py-2"><span class="rounded-full border px-2 py-0.5 text-xs {{ $vClass }}">{{ __($vKey) }}</span></td>
                                <td class="px-2 py-2 text-xs">{{ $comparison->confidence->label() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>

        <x-card :title="__('reconciliation.evidence_title')">
            <ul class="divide-y divide-slate-100 text-sm">
                @foreach ($result->breakdown as $line)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2" data-line="{{ $line->key }}">
                        <span>{{ __('reconciliation.lines.'.$line->key) }} · <span class="text-slate-500">{{ $line->confidence->label() }}</span></span>
                        <span class="font-medium">{{ $quantities->format($line->quantity, scale: 3) }}
                            @foreach ($line->evidence as $evidence)
                                @if ($evidence->type === 'measurement_event')
                                    · <a class="text-brand-600 hover:underline" href="{{ route('operations.quantities.index', $operation) }}">{{ __('reconciliation.view_figure') }}</a>
                                @elseif ($evidence->type === 'operation')
                                    · <a class="text-brand-600 hover:underline" href="{{ route('operations.show', $operation) }}">{{ __('reconciliation.view_operation') }}</a>
                                @endif
                            @endforeach
                            @if (str_contains($line->key, 'weighbridge') && $canTrips)
                                · <a class="text-brand-600 hover:underline" href="{{ route('operations.trips.index', $operation) }}">{{ __('trips.open_trips') }}</a>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        </x-card>

        @if ($legRows !== [])
            <x-card :title="__('reconciliation.legs_title')" :description="__('reconciliation.legs_help')">
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[34rem] text-left text-sm">
                        <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th class="px-2 py-2.5">{{ __('trips.fields.vehicle') }}</th><th class="px-2 py-2.5 text-right">{{ __('trips.port') }}</th><th class="px-2 py-2.5 text-right">{{ __('trips.destination') }}</th><th class="px-2 py-2.5 text-right">{{ __('trips.difference') }}</th><th class="px-2 py-2.5">{{ __('reconciliation.verdict_label') }}</th></tr></thead>
                        <tbody>
                            @foreach ($legRows as $row)
                                @php
                                    [$vKey, $vClass] = $verdict($row['within']);
                                @endphp
                                <tr class="border-t border-slate-100" data-leg-row>
                                    <td class="whitespace-nowrap px-2 py-1">@if ($canTrips)<a class="font-mono text-brand-700 hover:underline" href="{{ route('operations.trips.index', [$operation, 'q' => $row['leg']->vehicle]) }}">{{ $row['leg']->vehicle }}</a>@else<span class="font-mono text-slate-800">{{ $row['leg']->vehicle }}</span>@endif <span class="text-xs text-slate-500">#{{ $row['leg']->sequence }}</span></td>
                                    <td class="whitespace-nowrap px-2 py-1 text-right">{{ $quantities->format($row['leg']->portNet, scale: 3) }}</td>
                                    <td class="whitespace-nowrap px-2 py-1 text-right">{{ $row['leg']->destinationNet ? $quantities->format($row['leg']->destinationNet, scale: 3) : '—' }}</td>
                                    <td @class(['whitespace-nowrap px-2 py-1 text-right', 'text-amber-700' => $row['variance']->base->isNegative()])>{{ ($row['variance']->base->isPositive() ? '+' : '').$quantities->format($row['variance'], App\Domain\Measurement\Enums\UnitOfMeasure::Kilogram, 0) }}</td>
                                    <td class="px-2 py-2.5"><span class="rounded-full border px-2 py-0.5 text-xs {{ $vClass }}">{{ __($vKey) }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        @endif
    @endif

    <x-card :title="__('reconciliation.history_title')">
        @if ($runs->isEmpty())
            <p class="text-sm text-slate-500">{{ __('reconciliation.no_runs') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th class="px-2 py-2.5">{{ __('reconciliation.run_at') }}</th><th class="px-2 py-2.5">{{ __('reconciliation.stage') }}</th><th class="px-2 py-2.5 text-right">{{ __('reconciliation.variance') }}</th><th class="px-2 py-2.5">{{ __('reconciliation.verdict_label') }}</th><th class="px-2 py-2.5 text-right">{{ __('reconciliation.exposure') }}</th><th class="px-2 py-2.5">{{ __('reconciliation.fingerprint') }}</th></tr></thead>
                    <tbody>
                        @foreach ($runs as $run)
                            @php
                                [$vKey, $vClass] = $verdict($run->within_tolerance);
                            @endphp
                            <tr class="border-t border-slate-100" data-run-row>
                                <td class="whitespace-nowrap px-2 py-1">{{ $time->format($run->created_at ?? now()) }}<br><span class="text-xs text-slate-500">{{ $run->runBy?->name }}</span></td>
                                <td class="px-2 py-2.5">{{ $run->stage->label() }}</td>
                                <td class="whitespace-nowrap px-2 py-1 text-right">{{ $signed($run->variance()) }}<br><span class="text-xs">{{ $pct($run->variance_pct) }}</span></td>
                                <td class="px-2 py-2.5"><span class="rounded-full border px-2 py-0.5 text-xs {{ $vClass }}">{{ __($vKey) }}</span></td>
                                <td class="whitespace-nowrap px-2 py-1 text-right">{{ $run->exposure()?->format() ?? '—' }}</td>
                                <td class="px-2 py-2.5 font-mono text-xs text-slate-500" title="{{ $run->fingerprint }}">{{ substr($run->fingerprint, 0, 12) }}… · {{ $run->engine_version }}
                                    @can('create', [App\Models\CaseFile::class, $operation])
                                        <br><a class="font-sans text-brand-700 underline" href="{{ route('cases.create', ['run' => $run->ulid]) }}" data-open-case-run>{{ __('cases.open_from_run') }}</a>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</x-layouts.app>
