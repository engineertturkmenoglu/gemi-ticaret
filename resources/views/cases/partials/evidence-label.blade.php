@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
@switch(true)
    @case($subject instanceof App\Models\Anomaly)
        {{ $subject->rule->label() }} — {{ $subject->description() }}
        @break
    @case($subject instanceof App\Models\TransportLeg)
        {{ $subject->vehicle_display }} #{{ $subject->sequence }} · {{ $subject->status->label() }}
        @break
    @case($subject instanceof App\Models\MeasurementEvent)
        {{ __('cases.measurement_label', ['point' => __('cases.points.'.$subject->point->value), 'quantity' => $quantities->format($subject->quantity(), scale: 3)]) }}@if ($subject->ticket_number) · {{ $subject->ticket_number }}@endif
        @break
    @case($subject instanceof App\Models\PhotoEvidence)
        {{ $subject->status->label() }}
        @break
    @case($subject instanceof App\Models\ReconciliationRun)
        {{ $subject->stage->label() }} · {{ $quantities->format($subject->variance(), scale: 3) }} · {{ substr($subject->fingerprint, 0, 12) }}…
        @break
    @case($subject instanceof App\Models\LaytimeCalculation)
        {{ $subject->stage->label() }} · {{ $subject->demurrage()?->format() ?? $subject->despatch()?->format() ?? '—' }} · {{ substr($subject->fingerprint, 0, 12) }}…
        @break
    @case($subject instanceof App\Models\SofEvent)
        {{ $subject->loadMissing('type')->type->label() }}
        @break
    @case($subject instanceof App\Models\Document)
        {{ $subject->title }}
        @break
    @default
        —
@endswitch
