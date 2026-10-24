@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
<x-layouts.app :title="__('reporting.executive.title')">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <h2 class="text-lg font-semibold text-slate-900">{{ __('reporting.executive.title') }}</h2>
            <p class="mt-1 text-sm text-slate-600">{{ __('reporting.executive.subtitle', ['currency' => $summary->currency]) }}</p>
        </div>
        @if ($enabled)
            <form method="POST" action="{{ route('executive.reading') }}">
                @csrf
                @if ($interpretation)<input type="hidden" name="refresh" value="1">@endif
                <x-button variant="secondary" data-explain>{{ $interpretation ? __('ai.explain.again') : __('reporting.executive.ask') }}</x-button>
            </form>
        @endif
    </div>

    @error('ai')<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" data-ai-error>{{ $message }}</div>@enderror

    <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <dt class="text-xs text-slate-500">{{ __('reporting.executive.active') }}</dt>
            <dd class="mt-1 text-2xl font-semibold" data-kpi-active>{{ $summary->activeOperations }}</dd>
            @if ($summary->cargoInProgress)<dd class="mt-1 text-xs text-slate-500">{{ $quantities->format($summary->cargoInProgress) }}</dd>@endif
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <dt class="text-xs text-slate-500">{{ __('reporting.executive.exceptions') }}</dt>
            <dd @class(['mt-1 text-2xl font-semibold', 'text-amber-800' => $summary->exceptionCount() > 0]) data-kpi-exceptions>{{ $summary->exceptionCount() }}</dd>
            <dd class="mt-1 text-xs text-slate-500">
                @foreach ($summary->exceptionsBySeverity as $severity => $count)
                    {{ App\Domain\Anomaly\Enums\AnomalySeverity::from($severity)->label() }} {{ $count }}@if (! $loop->last) · @endif
                @endforeach
            </dd>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <dt class="text-xs text-slate-500">{{ __('reporting.executive.demurrage') }}</dt>
            <dd @class(['mt-1 text-2xl font-semibold', 'text-red-700' => ! $summary->demurrageExposure->isZero()]) data-kpi-demurrage>{{ $summary->demurrageExposure->format() }}</dd>
            <dd class="mt-1 text-xs text-slate-500">{{ __('reporting.executive.on_demurrage', ['count' => count($summary->onDemurrage)]) }}</dd>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4">
            <dt class="text-xs text-slate-500">{{ __('reporting.executive.result') }}</dt>
            <dd @class(['mt-1 text-2xl font-semibold', 'text-red-700' => $summary->completedResult->isNegative()]) data-kpi-result>{{ $summary->completedResult->format() }}</dd>
            <dd class="mt-1 text-xs text-slate-500">{{ __('reporting.executive.completed', ['count' => count($summary->completed)]) }}</dd>
        </div>
    </dl>

    @if ($interpretation)
        <x-card :title="__('reporting.executive.reading_title')" :description="__('ai.explain.reading_help', ['model' => $interpretation->interaction?->model ?? '—', 'version' => $interpretation->prompt_version])">
            <div class="prose prose-sm max-w-none whitespace-pre-line text-slate-800" data-explanation>{{ $interpretation->body }}</div>
            <p class="mt-4 text-xs text-slate-500">{{ __('ai.explain.cited', ['ids' => implode(', ', $interpretation->citedIds()), 'count' => count($interpretation->citedIds())]) }} · <x-datetime :value="$interpretation->created_at" /></p>
        </x-card>
    @endif

    <div class="grid gap-4 lg:grid-cols-2">
        <x-card :title="__('reporting.executive.time_bars')">
            @if ($summary->timeBars === [])
                <p class="text-sm text-slate-500" data-no-time-bars>{{ __('reporting.executive.no_time_bars') }}</p>
            @else
                <ul class="divide-y divide-slate-100 text-sm">
                    @foreach ($summary->timeBars as $row)
                        <li class="flex flex-wrap items-baseline justify-between gap-2 py-2" data-time-bar="{{ $row['reference'] }}">
                            <span class="min-w-0"><a href="{{ route('cases.show', $row['ulid']) }}" class="font-medium text-brand-600 hover:underline">{{ $row['reference'] }}</a> <span class="text-slate-600">{{ $row['title'] }}</span></span>
                            <span @class(['tabular-nums', 'font-semibold text-red-700' => $row['days'] <= 14, 'text-slate-600' => $row['days'] > 14])>
                                {{ $row['due']->toDateString() }} · {{ __('reporting.executive.days_left', ['days' => $row['days']]) }}
                                @if ($row['amount']) · {{ $row['amount']->format() }} @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        <x-card :title="__('reporting.executive.invoices')" :description="__('reporting.executive.invoices_help', ['amount' => $summary->payableAwaitingApproval->format()])">
            @if ($summary->invoicesToApprove === [])
                <p class="text-sm text-slate-500" data-no-invoices>{{ __('reporting.executive.no_invoices') }}</p>
            @else
                <ul class="divide-y divide-slate-100 text-sm">
                    @foreach ($summary->invoicesToApprove as $row)
                        <li class="flex flex-wrap items-baseline justify-between gap-2 py-2" data-invoice="{{ $row['number'] }}">
                            <span class="min-w-0"><a href="{{ route('invoices.show', $row['ulid']) }}" class="font-medium text-brand-600 hover:underline">{{ $row['number'] }}</a> <span class="text-slate-600">{{ $row['counterparty'] }}</span></span>
                            <span class="tabular-nums">
                                {{ $row['total']->format() }}
                                @if ($row['overbilled'])<span class="ml-1 rounded bg-red-100 px-1.5 text-xs font-medium text-red-800" data-overbilled>{{ __('reporting.executive.overbilled') }}</span>@endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    </div>

    <x-card :title="__('reporting.executive.facts_title')" :description="__('reporting.executive.facts_help')">
        @php
            $cited = $interpretation ? $interpretation->citedIds() : [];
        @endphp
        <ul class="divide-y divide-slate-100 text-sm">
            @foreach ($pack->facts as $fact)
                <li class="grid gap-1 py-2 sm:grid-cols-[2.5rem_18rem_minmax(0,1fr)] sm:items-baseline sm:gap-3" data-fact="{{ $fact->key }}">
                    <span @class(['font-mono text-xs', 'font-semibold text-brand-700' => in_array($fact->id, $cited, true), 'text-slate-400' => ! in_array($fact->id, $cited, true)])>{{ $fact->id }}</span>
                    <span class="min-w-0 text-slate-600">{{ $fact->label }}</span>
                    <span class="min-w-0 break-words">
                        @if ($fact->isMissing())
                            <span class="text-amber-800" data-fact-missing>{{ __('ai.explain.not_recorded') }}</span>
                        @else
                            <span class="font-medium text-slate-900">{{ $fact->value }}</span>
                        @endif
                        @if ($fact->note)<span class="block text-xs text-slate-500">{{ $fact->note }}</span>@endif
                    </span>
                </li>
            @endforeach
        </ul>
        @if ($summary->gaps !== [])
            <ul class="mt-3 list-inside list-disc text-xs text-amber-800" data-gaps>
                @foreach ($summary->gaps as $gap)<li>{{ __($gap, ['count' => $summary->unconvertedLines]) }}</li>@endforeach
            </ul>
        @endif
        @if (! $enabled && ! $interpretation)
            <p class="mt-3 text-xs text-slate-500" data-ai-off>{{ __('ai.explain.disabled') }}</p>
        @endif
    </x-card>
</x-layouts.app>
