{{-- Where the operation stands in its own lifecycle: what is done, what it is doing, what is ahead.
     $steps comes from the controller as [status, state (done|current|ahead), date|null]. --}}
<section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-900/[0.03] sm:p-5" data-operation-stepper="{{ $operation->status->value }}">
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <p class="text-sm text-slate-600">
            <span class="eyebrow">{{ __('operations.stepper.step', ['done' => $stepNumber, 'total' => count($steps)]) }}</span>
            <span class="ml-2 font-serif text-base font-semibold text-slate-900">{{ $operation->status->label() }}</span>
        </p>
        <p class="text-sm text-slate-500" data-stepper-next>
            @if ($nextStep)
                {{ __('operations.stepper.next', ['status' => $nextStep->label()]) }}
            @else
                {{ __('operations.stepper.finished') }}
            @endif
        </p>
    </div>

    <div class="mt-3 h-1.5 w-full overflow-hidden rounded-full bg-slate-100" role="presentation">
        <div class="h-full rounded-full bg-brand-600" style="width: {{ $stepperPct }}%"></div>
    </div>

    @if ($operation->status->value === 'cancelled')
        <p class="mt-3 text-sm text-red-800" data-stepper-cancelled>{{ __('operations.stepper.cancelled', ['reason' => $operation->cancellation_reason]) }}</p>
    @else
        <div class="-mx-1 mt-3 overflow-x-auto pb-1">
            <ol class="flex min-w-max gap-1 px-1">
                @foreach ($steps as $step)
                    <li @class([
                        'flex items-center gap-2 rounded-lg px-2 py-1.5',
                        'bg-brand-50' => $step['state'] === 'current',
                    ]) data-step="{{ $step['status']->value }}" data-step-state="{{ $step['state'] }}">
                        <span @class([
                            'flex h-5 w-5 shrink-0 items-center justify-center rounded-full text-[10px] font-semibold',
                            'bg-brand-600 text-white' => $step['state'] === 'done',
                            'bg-brass-500 text-white ring-4 ring-brass-100' => $step['state'] === 'current',
                            'border border-slate-300 bg-white text-slate-400' => $step['state'] === 'ahead',
                        ]) aria-hidden="true">{{ $step['state'] === 'done' ? '✓' : $loop->iteration }}</span>
                        <span class="whitespace-nowrap">
                            <span @class([
                                'block text-xs font-medium',
                                'text-slate-900' => $step['state'] !== 'ahead',
                                'text-slate-400' => $step['state'] === 'ahead',
                            ])>{{ $step['status']->label() }}</span>
                            @if ($step['date'])
                                <span class="block text-[11px] text-slate-500">{{ $step['date'] }}</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ol>
        </div>
    @endif
</section>
