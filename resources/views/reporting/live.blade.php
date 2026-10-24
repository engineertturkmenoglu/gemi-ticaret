@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
@inject('time', 'App\Domain\Time\Services\DisplayTime')
@php
    use App\Domain\Operation\Enums\OperationStatus;
    use Brick\Math\RoundingMode;

    $duration = function (int $minutes): string {
        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);

        return __('laytime.duration', ['days' => $days, 'hours' => str_pad((string) $hours, 2, '0', STR_PAD_LEFT), 'minutes' => str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT)]);
    };
    // One colour per contract type, so a card's commercial set-up reads at a glance.
    $contractTone = fn (App\Domain\Contract\Enums\ContractType $type): string => match ($type) {
        App\Domain\Contract\Enums\ContractType::Purchase => 'bg-violet-50 text-violet-700 ring-violet-200',
        App\Domain\Contract\Enums\ContractType::Sales => 'bg-emerald-50 text-emerald-700 ring-emerald-200',
        App\Domain\Contract\Enums\ContractType::VoyageCharter, App\Domain\Contract\Enums\ContractType::ContractOfAffreightment, App\Domain\Contract\Enums\ContractType::TimeCharter => 'bg-sky-50 text-sky-700 ring-sky-200',
        default => 'bg-slate-100 text-slate-700 ring-slate-200',
    };
    $statusBand = fn (OperationStatus $status): string => match ($status) {
        OperationStatus::Discharging => 'from-brand-600 via-brand-500 to-brass-500',
        OperationStatus::Berthed => 'from-sky-600 to-brass-500',
        default => 'from-indigo-500 to-sky-500',
    };
    $severityTone = ['critical' => 'bg-red-600 text-white', 'high' => 'bg-orange-500 text-white', 'medium' => 'bg-amber-400 text-amber-950', 'low' => 'bg-sky-400 text-white'];
    $ring = 2 * M_PI * 52;
@endphp
<x-layouts.app :title="__('live.title')">
    {{-- The live board refreshes itself while it is open and visible. --}}
    <div data-auto-refresh="120" hidden></div>

    <section class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-navy-950 via-navy-900 to-brand-700 px-5 py-6 text-white shadow-lift sm:px-8 sm:py-8">
        <div class="pointer-events-none absolute -right-20 -top-28 h-80 w-80 rounded-full bg-brass-500/25 blur-3xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -bottom-36 left-10 h-80 w-80 rounded-full bg-brand-400/30 blur-3xl" aria-hidden="true"></div>
        <svg class="pointer-events-none absolute inset-x-0 bottom-0 h-24 w-full text-white/[0.06]" viewBox="0 0 1200 120" preserveAspectRatio="none" aria-hidden="true"><path fill="currentColor" d="M0 60c150 40 300 40 450 0s300-40 450 0 300 40 300 0v60H0Z"/><path fill="currentColor" d="M0 85c150 30 300 30 450 0s300-30 450 0 300 30 300 0v35H0Z"/></svg>

        <div class="relative flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
            <div>
                <p class="flex items-center gap-2 text-xs font-semibold uppercase tracking-[0.12em] text-brass-300">
                    <span class="relative flex h-2 w-2"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span><span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-400"></span></span>
                    {{ __('live.eyebrow') }}
                </p>
                <h2 class="mt-1.5 text-2xl font-semibold tracking-tight sm:text-3xl">{{ __('live.heading') }}</h2>
                <p class="mt-2 max-w-2xl text-sm leading-relaxed text-white/75">{{ __('live.lede') }}</p>
            </div>
            <p class="text-xs text-white/60">{{ __('live.updated', ['time' => $time->format(now())]) }} · {{ __('live.auto_refresh') }}</p>
        </div>

        <div class="relative mt-7 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
            @foreach (array_filter([
                ['under_way', (string) $totals['underWay'], 'text-white'],
                ['cargo', $quantities->format($totals['cargo'], scale: 0), 'text-white'],
                ['last24', $quantities->format($totals['last24'], scale: 0), 'text-brass-300'],
                ['in_transit', (string) $totals['inTransit'], 'text-white'],
                $canSeeMoney && $portfolio ? ['demurrage', $portfolio->demurrageExposure->format(), $portfolio->demurrageExposure->amount->isPositive() ? 'text-amber-300' : 'text-white'] : null,
                $canSeeExceptions ? ['exceptions', (string) $totals['exceptions'], $totals['exceptions'] > 0 ? 'text-rose-300' : 'text-white'] : null,
            ]) as [$key, $figure, $tone])
                <div class="rounded-2xl bg-white/[0.08] px-4 py-3.5 ring-1 ring-white/10 backdrop-blur" data-live-total="{{ $key }}">
                    <p class="text-xs font-medium text-white/70">{{ __('live.totals.'.$key) }}</p>
                    <p class="mt-1 truncate text-xl font-semibold tabular-nums tracking-tight sm:text-2xl {{ $tone }}">{{ $figure }}</p>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Where the ships are. --}}
    <x-card :title="__('live.map.title')" :description="__('live.map.help')" data-live-map>
        @if ($fleet !== [])
            <div class="mb-3 flex flex-wrap gap-4 text-xs text-slate-600">
                <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-full bg-[#2557e3] ring-2 ring-white shadow"></span>{{ __('live.map.under_way') }}</span>
                <span class="inline-flex items-center gap-1.5"><span class="h-3 w-3 rounded-full bg-[#7c3aed] ring-2 ring-white shadow"></span>{{ __('live.map.coming') }}</span>
            </div>
            <div class="h-96 overflow-hidden rounded-xl ring-1 ring-slate-200 sm:h-[30rem]" data-vessel-map data-fleet='@json($fleet)'></div>
        @else
            <p class="text-sm text-slate-500">{{ __('live.map.none') }}</p>
        @endif
    </x-card>

    @if ($activeCapped)
        <p class="text-sm text-slate-500">{{ __('live.capped', ['count' => count($active)]) }}</p>
    @endif

    {{-- One card per ship under way. --}}
    @forelse ($active as $item)
        @php
            $operation = $item['operation'];
            $progress = $item['progress'];
            $laytime = $progress->laytime;
            $zone = $operation->dischargePort->zone();
            $pct = $progress->progressPct !== null ? min(100, max(0, $progress->progressPct->toFloat())) : null;
            $ships = $operation->operationVessels->pluck('vessel.name')->filter()->values();
        @endphp
        <article class="surface overflow-hidden" data-live-operation="{{ $operation->ulid }}">
            <div class="h-1.5 bg-gradient-to-r {{ $statusBand($operation->status) }}"></div>

            <header class="flex flex-col gap-4 border-b border-slate-100 px-5 py-5 sm:px-6 lg:flex-row lg:items-center lg:justify-between">
                <div class="flex min-w-0 items-center gap-4">
                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-md shadow-brand-900/20" aria-hidden="true">
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5 12 9l8.25 4.5M5.25 12.75 6 18.75m12.75-6L18 18.75M12 9V3.75m0 0h3m-3 0H9M2.25 20.25c1.5 0 1.5-1.5 3-1.5s1.5 1.5 3 1.5 1.5-1.5 3-1.5 1.5 1.5 3 1.5 1.5-1.5 3-1.5 1.5 1.5 3 1.5"/></svg>
                    </span>
                    <div class="min-w-0">
                        <h3 class="truncate text-lg font-semibold text-slate-900">
                            {{ $ships->isNotEmpty() ? $ships->implode(' + ') : ($operation->vessel?->name ?? __('operations.no_vessel')) }}
                        </h3>
                        <p class="truncate text-sm text-slate-500">
                            <span class="font-mono">{{ $operation->reference }}</span> · {{ $operation->commodity->name }}
                            @if ($operation->title) · {{ $operation->title }} @endif
                        </p>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="rounded-full bg-brand-50 px-3 py-1 text-xs font-semibold text-brand-700 ring-1 ring-inset ring-brand-200">{{ $operation->status->label() }}</span>
                    @foreach ($item['reasons'] as $reason)
                        <span class="rounded-full bg-amber-50 px-3 py-1 text-xs font-medium text-amber-800 ring-1 ring-inset ring-amber-200">⚠ {{ $reason->label() }}</span>
                    @endforeach
                    <x-button variant="secondary" :href="route('operations.show', $operation)">{{ __('live.card.open') }}</x-button>
                </div>
            </header>

            {{-- The route, the ship at the end she is working, and the lifecycle under it. --}}
            <div class="border-b border-slate-100 px-5 py-5 sm:px-6">
                <div class="flex items-center gap-3">
                    <div class="min-w-0 text-left">
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('sof.port_sides.load') }}</p>
                        <p class="truncate font-semibold text-slate-800">{{ $operation->loadPort->name }}</p>
                        <p class="font-mono text-xs text-slate-500">{{ $operation->loadPort->unlocode }}</p>
                    </div>
                    <div class="relative mx-2 h-10 flex-1" aria-hidden="true">
                        <div class="absolute inset-x-0 top-1/2 h-0.5 -translate-y-1/2 rounded-full bg-gradient-to-r from-violet-300 via-brand-300 to-brand-600"></div>
                        <div class="absolute left-0 top-1/2 h-3 w-3 -translate-y-1/2 rounded-full bg-violet-500 ring-4 ring-violet-100"></div>
                        <div class="absolute right-0 top-1/2 h-3 w-3 -translate-y-1/2 rounded-full bg-brand-600 ring-4 ring-brand-100"></div>
                        <div class="absolute right-6 top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-full bg-white text-brand-700 shadow-md ring-1 ring-slate-200">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5 12 9l8.25 4.5M5.25 12.75 6 18.75m12.75-6L18 18.75M12 9V3.75"/></svg>
                        </div>
                    </div>
                    <div class="min-w-0 text-right">
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('sof.port_sides.discharge') }}</p>
                        <p class="truncate font-semibold text-slate-800">{{ $operation->dischargePort->name }}</p>
                        <p class="font-mono text-xs text-slate-500">{{ $operation->dischargePort->unlocode }}</p>
                    </div>
                </div>

                <ol class="mt-5 grid grid-cols-3 gap-y-3 sm:grid-cols-9" aria-label="{{ __('live.card.lifecycle') }}">
                    @foreach ($item['lifecycle']['steps'] as $step)
                        <li class="flex flex-col items-center text-center">
                            <span @class([
                                'flex h-7 w-7 items-center justify-center rounded-full text-[11px] font-bold',
                                'bg-emerald-500 text-white' => $step['state'] === 'done',
                                'bg-brand-600 text-white ring-4 ring-brand-100' => $step['state'] === 'current',
                                'bg-slate-100 text-slate-400' => $step['state'] === 'ahead',
                            ])>{{ $step['state'] === 'done' ? '✓' : $loop->iteration }}</span>
                            <span @class(['mt-1 text-[11px] font-medium leading-tight', 'text-slate-900' => $step['state'] === 'current', 'text-slate-500' => $step['state'] !== 'current'])>{{ $step['status']->label() }}</span>
                            @if ($step['date'])<span class="text-[10px] text-slate-400">{{ $step['date'] }}</span>@endif
                        </li>
                    @endforeach
                </ol>
            </div>

            <div class="grid gap-px bg-slate-100 lg:grid-cols-3">
                {{-- Discharge progress --}}
                <div class="flex items-center gap-5 bg-white px-5 py-5 sm:px-6">
                    <div class="relative h-32 w-32 shrink-0">
                        <svg class="h-32 w-32 -rotate-90" viewBox="0 0 120 120" aria-hidden="true">
                            <circle cx="60" cy="60" r="52" fill="none" stroke="currentColor" stroke-width="12" class="text-slate-100"/>
                            @if ($pct !== null)
                                <circle cx="60" cy="60" r="52" fill="none" stroke-width="12" stroke-linecap="round"
                                        stroke="url(#ring-{{ $operation->ulid }})" stroke-dasharray="{{ $ring }}" stroke-dashoffset="{{ $ring * (1 - $pct / 100) }}"/>
                            @endif
                            <defs><linearGradient id="ring-{{ $operation->ulid }}" x1="0" y1="0" x2="1" y2="1"><stop offset="0%" stop-color="var(--color-brand-500)"/><stop offset="100%" stop-color="var(--color-brass-500)"/></linearGradient></defs>
                        </svg>
                        <div class="absolute inset-0 flex flex-col items-center justify-center">
                            <span class="text-2xl font-semibold tabular-nums text-slate-900">{{ $pct !== null ? $progress->progressPct->toScale(0, RoundingMode::HalfUp).'%' : '—' }}</span>
                            <span class="text-[11px] text-slate-500">{{ __('live.card.discharged') }}</span>
                        </div>
                    </div>
                    <div class="min-w-0 space-y-1.5 text-sm">
                        <p class="text-lg font-semibold tabular-nums text-slate-900">{{ $quantities->format($progress->discharged, scale: 0) }}</p>
                        @if ($progress->reference)
                            <p class="text-slate-500">{{ __('live.card.of_bl', ['total' => $quantities->format($progress->reference, scale: 0)]) }}</p>
                        @endif
                        @if ($progress->remaining)
                            <p class="text-slate-500">{{ __('live.card.remaining', ['quantity' => $quantities->format($progress->remaining, scale: 0)]) }}</p>
                        @endif
                        <p class="pt-1 text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('live.card.completion') }}</p>
                        <p class="font-medium text-slate-800">{{ $progress->estimatedCompletion ? $time->format($progress->estimatedCompletion, $zone) : __('live.card.no_estimate') }}</p>
                    </div>
                </div>

                {{-- Rate and laytime --}}
                <div class="space-y-5 bg-white px-5 py-5 sm:px-6">
                    <div>
                        <div class="flex items-baseline justify-between gap-3">
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('live.card.rate') }}</p>
                            <p class="text-sm font-semibold tabular-nums text-slate-900">{{ $quantities->format($progress->last24Hours, scale: 0) }}</p>
                        </div>
                        @if ($progress->requiredPerDay && $progress->requiredPerDay->base->isPositive())
                            @php
                                $ratePct = min(100, (int) round($progress->last24Hours->base->toFloat() * 100 / $progress->requiredPerDay->base->toFloat()));
                            @endphp
                            <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-slate-100">
                                <div @class(['h-full rounded-full', 'bg-amber-500' => $progress->isBehindRequiredRate(), 'bg-emerald-500' => ! $progress->isBehindRequiredRate()]) style="width: {{ $ratePct }}%"></div>
                            </div>
                            <p class="mt-1.5 flex justify-between gap-2 text-xs">
                                <span @class(['font-medium', 'text-amber-700' => $progress->isBehindRequiredRate(), 'text-emerald-700' => ! $progress->isBehindRequiredRate()])>{{ $progress->isBehindRequiredRate() ? __('live.card.behind') : __('live.card.on_pace') }}</span>
                                <span class="text-slate-500">{{ __('live.card.required', ['rate' => $quantities->format($progress->requiredPerDay, scale: 0)]) }}</span>
                            </p>
                        @endif
                    </div>

                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('live.card.laytime') }}</p>
                        @if ($laytime)
                            @php
                                $used = $laytime->allowedMinutes > 0 ? min(100, (int) round($laytime->usedMinutes * 100 / max(1, $laytime->allowedMinutes))) : 100;
                            @endphp
                            <div class="mt-2 h-2.5 overflow-hidden rounded-full bg-slate-100">
                                <div @class(['h-full rounded-full', 'bg-gradient-to-r from-amber-400 to-red-500' => $laytime->isOnDemurrage(), 'bg-gradient-to-r from-brand-500 to-brass-500' => ! $laytime->isOnDemurrage()]) style="width: {{ $used }}%"></div>
                            </div>
                            <p class="mt-1.5 text-xs text-slate-500">{{ __('live.card.laytime_used', ['used' => $duration($laytime->usedMinutes), 'allowed' => $duration($laytime->allowedMinutes)]) }}</p>
                            @if ($laytime->isOnDemurrage() && $laytime->laytimeExpiredAt)
                                <p class="mt-1 text-sm font-medium text-red-600">{{ __('live.card.on_demurrage', ['since' => $time->format($laytime->laytimeExpiredAt, $zone)]) }}</p>
                                @if ($canSeeMoney && $progress->demurrageAgainstUs())
                                    <p class="text-lg font-semibold tabular-nums text-red-600">{{ $progress->demurrageAgainstUs()->format() }}</p>
                                @endif
                            @else
                                <p class="mt-1 text-sm font-medium text-emerald-700">{{ __('live.card.laytime_left', ['left' => $duration($laytime->remainingMinutes)]) }}</p>
                            @endif
                        @else
                            <p class="mt-1.5 text-sm text-slate-500">{{ __('live.card.no_laytime') }}</p>
                        @endif
                    </div>
                </div>

                {{-- Contracts --}}
                <div class="bg-white px-5 py-5 sm:px-6">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('live.card.contracts') }}</p>
                    @if ($operation->contracts->isEmpty())
                        <p class="mt-2 text-sm text-slate-500">{{ __('live.card.no_contracts') }}</p>
                    @else
                        <ul class="mt-2 space-y-2">
                            @foreach ($operation->contracts as $contract)
                                <li class="flex items-start gap-2.5">
                                    <span class="mt-0.5 shrink-0 rounded-md px-1.5 py-0.5 text-[10px] font-semibold uppercase ring-1 ring-inset {{ $contractTone($contract->contract_type) }}">{{ $contract->contract_type->label() }}</span>
                                    <div class="min-w-0 text-sm">
                                        @if ($canSeeContracts)
                                            <a href="{{ route('contracts.show', $contract) }}" class="font-medium text-slate-900 hover:text-brand-700">{{ $contract->reference }}</a>
                                        @else
                                            <span class="font-medium text-slate-900">{{ $contract->reference }}</span>
                                        @endif
                                        <p class="truncate text-xs text-slate-500">{{ $contract->counterparty?->name }} · {{ $contract->status->label() }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>

            <div class="grid gap-px border-t border-slate-100 bg-slate-100 lg:grid-cols-3">
                {{-- What the statement of facts last recorded --}}
                <div class="bg-white px-5 py-5 sm:px-6">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('live.card.events') }}</p>
                    @if ($item['events']->isEmpty())
                        <p class="mt-2 text-sm text-slate-500">{{ __('live.card.no_events') }}</p>
                    @else
                        <ol class="relative mt-3 space-y-3 border-l-2 border-brand-100 pl-4">
                            @foreach ($item['events'] as $event)
                                <li class="relative">
                                    <span class="absolute -left-[21px] top-1 h-2.5 w-2.5 rounded-full bg-brand-500 ring-4 ring-white"></span>
                                    <p class="text-sm font-medium text-slate-800">{{ $event->type->label() }}</p>
                                    <p class="text-xs text-slate-500">{{ $event->port_side->label() }} · {{ $event->occurred_at->setTimezone($operation->portFor($event->port_side)->zone())->isoFormat('D MMM HH:mm') }}</p>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>

                {{-- Trucks --}}
                <div class="bg-white px-5 py-5 sm:px-6">
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('live.card.trucks') }}</p>
                    @if (! $progress->logistics->hasOurTrucks())
                        <p class="mt-3 rounded-xl bg-slate-50 px-3 py-2.5 text-sm text-slate-600 ring-1 ring-inset ring-slate-200">{{ $progress->logistics->label() }}</p>
                        <p class="mt-2 text-xs text-slate-500">{{ $progress->logistics->description() }}</p>
                    @else
                    <div class="mt-3 grid grid-cols-2 gap-3">
                        <div class="rounded-xl bg-violet-50 px-3 py-2.5 ring-1 ring-inset ring-violet-100">
                            <p class="text-xl font-semibold tabular-nums text-violet-700">{{ number_format($progress->legs) }}</p>
                            <p class="text-xs text-violet-700/80">{{ __('live.card.trips_label') }}</p>
                        </div>
                        <div class="rounded-xl bg-sky-50 px-3 py-2.5 ring-1 ring-inset ring-sky-100">
                            <p class="text-xl font-semibold tabular-nums text-sky-700">{{ number_format($progress->inTransit) }}</p>
                            <p class="text-xs text-sky-700/80">{{ __('live.card.in_transit_label') }}</p>
                        </div>
                    </div>
                    <p class="mt-3 text-xs text-slate-500">
                        {{ __('live.card.vehicles', ['count' => $progress->activeVehicles24Hours]) }}
                        @if ($progress->averagePayload) · {{ __('live.card.payload', ['quantity' => $quantities->format($progress->averagePayload, scale: 1)]) }} @endif
                    </p>
                    @endif
                </div>

                {{-- Exceptions and the ship's last sighting --}}
                <div class="space-y-4 bg-white px-5 py-5 sm:px-6">
                    @if ($canSeeExceptions)
                        <div>
                            <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('live.card.exceptions') }}</p>
                            @if ($progress->exceptionCount() === 0)
                                <p class="mt-2 inline-flex items-center gap-1.5 text-sm font-medium text-emerald-700">✓ {{ __('live.card.no_exceptions') }}</p>
                            @else
                                <a href="{{ route('operations.anomalies.index', $operation) }}" class="mt-2 flex flex-wrap gap-1.5">
                                    @foreach (array_reverse(App\Domain\Anomaly\Enums\AnomalySeverity::cases()) as $severity)
                                        @if (($progress->activeExceptions[$severity->value] ?? 0) > 0)
                                            <span class="rounded-full px-2.5 py-0.5 text-xs font-semibold {{ $severityTone[$severity->value] }}">{{ $progress->activeExceptions[$severity->value] }} · {{ $severity->label() }}</span>
                                        @endif
                                    @endforeach
                                </a>
                            @endif
                        </div>
                    @endif
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wide text-slate-400">{{ __('live.card.last_seen') }}</p>
                        @forelse ($item['positions'] as $vesselUlid => $sighting)
                            <p class="mt-1.5 text-sm text-slate-700">
                                <span class="font-medium">{{ $operation->operationVessels->firstWhere('vessel.ulid', $vesselUlid)?->vessel->name }}</span>
                                · {{ $sighting->reported_at->diffForHumans() }}
                                @if ($sighting->speed_knots !== null) · {{ __('live.card.speed', ['speed' => number_format((float) $sighting->speed_knots, 1)]) }} @endif
                                @if ($sighting->navigational_status) · {{ $sighting->navigational_status }} @endif
                            </p>
                        @empty
                            <p class="mt-1.5 text-sm text-slate-500">{{ __('live.card.not_seen') }}</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </article>
    @empty
        <x-card><p class="text-sm text-slate-500">{{ __('live.empty') }}</p></x-card>
    @endforelse

    <div class="grid items-start gap-5 xl:grid-cols-3 [&>*]:min-w-0">
        {{-- What is coming --}}
        <x-card :title="__('live.upcoming.title')" :description="__('live.upcoming.help')" class="xl:col-span-2">
            @if ($upcoming === [])
                <p class="text-sm text-slate-500">{{ __('live.upcoming.none') }}</p>
            @else
                <ul class="grid gap-3 md:grid-cols-2">
                    @foreach ($upcoming as $next)
                        @php
                            $operation = $next['operation'];
                        @endphp
                        <li class="rounded-2xl border border-slate-200 bg-gradient-to-br from-white to-slate-50 p-4">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <a href="{{ route('operations.show', $operation) }}" class="block truncate font-semibold text-slate-900 hover:text-brand-700">{{ $operation->vessel?->name ?? __('live.upcoming.no_vessel') }}</a>
                                    <p class="truncate text-xs text-slate-500"><span class="font-mono">{{ $operation->reference }}</span> · {{ $operation->commodity->name }} · {{ $operation->loadPort->unlocode }} → {{ $operation->dischargePort->unlocode }}</p>
                                </div>
                                <span @class([
                                    'shrink-0 rounded-xl px-2.5 py-1 text-center text-xs font-semibold',
                                    'bg-red-50 text-red-700 ring-1 ring-red-200' => $next['etaDays'] !== null && $next['etaDays'] < 0,
                                    'bg-brand-50 text-brand-700 ring-1 ring-brand-200' => $next['etaDays'] !== null && $next['etaDays'] >= 0,
                                    'bg-slate-100 text-slate-500' => $next['etaDays'] === null,
                                ])>
                                    {{ $next['etaDays'] === null ? __('live.upcoming.no_eta') : ($next['etaDays'] < 0 ? __('live.upcoming.overdue', ['count' => abs($next['etaDays'])]) : trans_choice('live.upcoming.in_days', $next['etaDays'], ['count' => $next['etaDays']])) }}
                                </span>
                            </div>
                            <div class="mt-3 flex flex-wrap gap-1.5">
                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-medium text-slate-700">{{ $operation->status->label() }}</span>
                                @foreach ($operation->contracts as $contract)
                                    <span class="rounded-full px-2.5 py-0.5 text-xs font-medium ring-1 ring-inset {{ $contractTone($contract->contract_type) }}">{{ $contract->reference }}</span>
                                @endforeach
                                @foreach ($next['reasons'] as $reason)
                                    <span class="rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-medium text-amber-800 ring-1 ring-inset ring-amber-200">⚠ {{ $reason->label() }}</span>
                                @endforeach
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        {{-- What just finished --}}
        <x-card :title="__('live.recent.title')">
            @if ($recent === [])
                <p class="text-sm text-slate-500">{{ __('live.recent.none') }}</p>
            @else
                <ul class="-my-2 divide-y divide-slate-100">
                    @foreach ($recent as $done)
                        <li class="flex items-center gap-3 py-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-emerald-600 ring-1 ring-emerald-100" aria-hidden="true">✓</span>
                            <div class="min-w-0">
                                <a href="{{ route('operations.show', $done['operation']) }}" class="block truncate text-sm font-semibold text-slate-900 hover:text-brand-700">{{ $done['operation']->vessel?->name ?? $done['operation']->reference }}</a>
                                <p class="truncate text-xs text-slate-500">
                                    <span class="font-mono">{{ $done['operation']->reference }}</span>
                                    @if ($done['completedAt']) · {{ __('live.recent.completed_on', ['date' => $time->local($done['completedAt'])->isoFormat('D MMM')]) }} @endif
                                </p>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    </div>
</x-layouts.app>
