{{-- Attaching a ticket photo to one measurement. --}}
@php
    $attachLabel = $measurement->point->value === 'weighbridge_port' ? __('trips.port') : __('trips.destination');
@endphp
@can('capture', [App\Models\TransportLeg::class, $operation])
    <form method="POST" action="{{ route('measurements.photos.store', $measurement) }}" enctype="multipart/form-data" class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-end">
        @csrf
        <div class="flex-1"><x-input :id="'photo-'.$measurement->ulid" name="photo" type="file" accept="image/*" capture="environment" :label="__('evidence.photo').' ('.$attachLabel.')'" required /></div>
        <x-button variant="secondary">{{ __('evidence.attach') }}</x-button>
    </form>
@endcan
