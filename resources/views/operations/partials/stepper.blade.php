{{-- Where the operation stands in its own lifecycle: what is done, what it is doing, what is ahead.
     $steps comes from the controller as [status, state (done|current|ahead), date|null]. --}}
<section data-operation-stepper="{{ $operation->status->value }}">
    <div class="flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
        <p class="text-sm text-slate-500">
            <span class="eyebrow">{{ __('operations.stepper.step', ['done' => $stepNumber, 'total' => count($steps)]) }}</span>
        </p>
        <p class="text-sm text-slate-500" data-stepper-next>
            @if ($nextStep)
                {{ __('operations.stepper.next', ['status' => $nextStep->label()]) }}
            @else
                {{ __('operations.stepper.finished') }}
            @endif
        </p>
    </div>

    <div class="mt-2 h-1 w-full overflow-hidden rounded-full bg-slate-200" role="presentation">
        <div class="h-full rounded-full bg-brand-600 transition-[width]" style="width: {{ $stepperPct }}%"></div>
    </div>

    @if ($operation->status->value === 'cancelled')
        <p class="mt-3 text-sm text-red-800" data-stepper-cancelled>{{ __('operations.stepper.cancelled', ['reason' => $operation->cancellation_reason]) }}</p>
    @else
        {{-- The steps themselves, read as a line of dates rather than a row of buttons. --}}
        <div class="-mx-4 mt-3 overflow-x-auto px-4 sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8">
            <ol class="flex min-w-max items-start gap-5 text-xs">
                @foreach ($steps as $step)
                    <li class="flex items-center gap-1.5" data-step="{{ $step['status']->value }}" data-step-state="{{ $step['state'] }}">
                        <span @class([
                            'h-1.5 w-1.5 shrink-0 rounded-full',
                            'bg-brand-600' => $step['state'] === 'done',
                            'bg-brass-500 ring-4 ring-brass-100' => $step['state'] === 'current',
                            'bg-slate-300' => $step['state'] === 'ahead',
                        ]) aria-hidden="true"></span>
                        <span class="whitespace-nowrap">
                            <span @class([
                                'font-medium',
                                'text-slate-900' => $step['state'] === 'current',
                                'text-slate-600' => $step['state'] === 'done',
                                'text-slate-400' => $step['state'] === 'ahead',
                            ])>{{ $step['status']->label() }}</span>
                            @if ($step['date'])
                                <span class="ml-1 text-slate-400">{{ $step['date'] }}</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ol>
        </div>
    @endif
</section>
