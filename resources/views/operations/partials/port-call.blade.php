{{-- $call: PortCallSnapshot, $port: Port --}}
@php
    $zone = $port->zone();
    $fmt = fn (?int $minutes) => $minutes === null ? '—' : __('sof.duration', ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60]);
    $milestones = [
        App\Domain\Sof\Enums\SofMilestone::Arrived,
        App\Domain\Sof\Enums\SofMilestone::NorTendered,
        App\Domain\Sof\Enums\SofMilestone::Berthed,
        App\Domain\Sof\Enums\SofMilestone::CommencedCargo,
        App\Domain\Sof\Enums\SofMilestone::CompletedCargo,
        App\Domain\Sof\Enums\SofMilestone::Sailed,
    ];
@endphp
<x-card :title="$call->side->label().' · '.$port->label()">
    <div class="flex flex-wrap items-center gap-2">
        <span @class([
            'rounded-full px-2 py-0.5 text-xs font-medium',
            'bg-slate-100 text-slate-700' => in_array($call->state->value, ['not_arrived', 'awaiting'], true),
            'bg-sky-50 text-sky-800' => $call->state->value === 'berthed',
            'bg-brand-50 text-brand-700' => $call->state->value === 'working',
            'bg-red-50 text-red-700' => $call->state->value === 'stopped',
            'bg-emerald-50 text-emerald-700' => in_array($call->state->value, ['completed', 'departed'], true),
        ])>{{ $call->state->label() }}</span>
        <span class="text-xs text-slate-500">{{ __('reconciliation.confidence_label') }}: {{ $call->confidence->label() }}</span>
    </div>

    @if ($call->openStoppages !== [])
        <p class="mt-2 text-sm text-red-700">⏸ {{ collect($call->openStoppages)->map(fn ($e) => $e->type->label())->implode(', ') }} — {{ __('sof.ongoing') }}</p>
    @endif

    <dl class="mt-3 grid grid-cols-1 gap-2 text-sm sm:grid-cols-2">
        @foreach ($milestones as $milestone)
            @if ($call->at($milestone))
                <div class="flex justify-between gap-2 sm:block">
                    <dt class="text-slate-500">{{ $call->event($milestone)->type->label() }}</dt>
                    <dd class="font-mono text-slate-800">{{ $call->at($milestone)->setTimezone($zone)->isoFormat('D MMM HH:mm') }}</dd>
                </div>
            @endif
        @endforeach
    </dl>

    <dl class="mt-3 grid grid-cols-2 gap-3 border-t border-slate-100 pt-3 text-sm lg:grid-cols-4">
        <div><dt class="text-slate-500">{{ __('sof.figures.waiting') }}</dt><dd class="font-medium text-slate-800">{{ $fmt($call->waitingBeforeBerthMinutes) }}</dd></div>
        <div><dt class="text-slate-500">{{ __('sof.figures.gross_cargo') }}</dt><dd class="font-medium text-slate-800">{{ $fmt($call->grossCargoMinutes) }}</dd></div>
        <div><dt class="text-slate-500">{{ __('sof.figures.stoppages') }}</dt><dd class="font-medium text-slate-800">{{ $fmt($call->grossCargoMinutes === null ? null : $call->stoppageMinutes) }}</dd></div>
        <div><dt class="text-slate-500">{{ __('sof.figures.net_working') }}</dt><dd class="font-medium text-slate-800">{{ $fmt($call->netWorkingMinutes) }}</dd></div>
    </dl>
    <p class="mt-2 text-xs text-slate-500">{{ __('sof.figures.note') }}</p>
</x-card>
