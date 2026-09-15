{{-- Ticket photos of one measurement with their EXIF check, plus the attach form for capturers. --}}
@php
    $pointLabel = $measurement->point->value === 'weighbridge_port' ? __('trips.port') : __('trips.destination');
    $badge = [
        'consistent' => 'bg-emerald-50 text-emerald-800 border-emerald-200',
        'partial' => 'bg-slate-50 text-slate-700 border-slate-200',
        'review' => 'bg-amber-50 text-amber-900 border-amber-300',
    ];
@endphp
@foreach ($measurement->photoEvidence as $evidence)
    <div class="mt-2 rounded-lg border p-2 text-xs {{ $badge[$evidence->status->value] }}" data-photo-evidence="{{ $evidence->status->value }}">
        <p class="flex flex-wrap items-center justify-between gap-2">
            <span class="font-semibold">{{ $pointLabel }} · {{ $evidence->status->label() }}</span>
            @can('view', $evidence->document)
                <a class="text-brand-700 underline" href="{{ route('documents.download', $evidence->document) }}">{{ __('evidence.view_photo') }}</a>
            @endcan
        </p>
        @if ($evidence->flagEnums() !== [])
            <ul class="mt-1 list-inside list-disc">
                @foreach ($evidence->flagEnums() as $flag)
                    <li @class(['font-medium' => $flag->isInconsistency()])>{{ $flag->label() }}</li>
                @endforeach
            </ul>
        @endif
        <p class="mt-1 text-slate-600">
            @if ($evidence->captured_at){{ __('evidence.captured', ['time' => $evidence->captured_at->setTimezone($zone)->format('d.m H:i')]) }}@endif
            @if ($evidence->time_delta_seconds !== null) · {{ __('evidence.time_delta', ['minutes' => intdiv(abs($evidence->time_delta_seconds), 60)]) }}@endif
            @if ($evidence->distance_m !== null && $evidence->reference_source) · {{ __('evidence.distance', ['distance' => number_format($evidence->distance_m, 0, ',', '.'), 'reference' => __('evidence.references.'.$evidence->reference_source)]) }}@endif
            @if ($evidence->port_distance_m !== null) · {{ __('evidence.port_distance', ['distance' => number_format($evidence->port_distance_m, 0, ',', '.')]) }}@endif
            @if ($evidence->camera_make || $evidence->camera_model) · {{ __('evidence.camera', ['camera' => trim($evidence->camera_make.' '.$evidence->camera_model)]) }}@endif
            @if ($evidence->software) · {{ __('evidence.software', ['software' => $evidence->software]) }}@endif
        </p>
    </div>
@endforeach
@can('capture', [App\Models\TransportLeg::class, $operation])
    <details class="mt-1 text-xs">
        <summary class="inline-flex min-h-11 cursor-pointer items-center text-brand-600">{{ __('evidence.attach') }} ({{ $pointLabel }})</summary>
        <form method="POST" action="{{ route('measurements.photos.store', $measurement) }}" enctype="multipart/form-data" class="flex flex-col gap-2 pb-2 sm:flex-row sm:items-end">
            @csrf
            <div class="flex-1"><x-input :id="'photo-'.$measurement->ulid" name="photo" type="file" accept="image/*" capture="environment" :label="__('evidence.photo')" required /></div>
            <x-button variant="secondary">{{ __('evidence.attach') }}</x-button>
        </form>
    </details>
@endcan
