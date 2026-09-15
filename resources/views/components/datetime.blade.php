@props(['value', 'zone' => null, 'seconds' => false])

@inject('displayTime', 'App\Domain\Time\Services\DisplayTime')

@if ($value)
    <time datetime="{{ $displayTime->iso($value) }}" title="{{ $displayTime->iso($value) }}" {{ $attributes }}>{{ $displayTime->format($value, $zone, $seconds) }}</time>
@endif
