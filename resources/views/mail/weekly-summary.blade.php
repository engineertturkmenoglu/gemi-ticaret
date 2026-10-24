@php
    $quantities = app(App\Domain\Measurement\Services\QuantityFormatter::class);
    $s = $summary;
    $change = function (int|string $now, int|string $before): string {
        $now = Brick\Math\BigDecimal::of((string) $now);
        $before = Brick\Math\BigDecimal::of((string) $before);
        if (! $before->isPositive()) {
            return '—';
        }
        $pct = $now->minus($before)->multipliedBy(100)->dividedBy($before, 0, Brick\Math\RoundingMode::HalfUp);

        return ($pct->isPositive() ? '+' : '').$pct.' %';
    };
    $zone = $s['zone'];
@endphp
<x-mail::message>
# {{ __('weekly.greeting', ['name' => $recipientName]) }}

{{ __('weekly.intro', ['company' => $s['company']->name, 'from' => $s['from']->locale(app()->getLocale())->isoFormat('D MMMM'), 'to' => $s['to']->locale(app()->getLocale())->isoFormat('D MMMM YYYY')]) }}

## {{ __('weekly.sections.week') }}

<x-mail::table>
| {{ __('weekly.figure') }} | {{ __('weekly.this_week') }} | {{ __('weekly.week_before') }} | {{ __('weekly.change') }} |
|:--|--:|--:|--:|
| {{ __('weekly.completed') }} | {{ $s['completed'] }} | {{ $s['completedBefore'] }} | {{ $change($s['completed'], $s['completedBefore']) }} |
| {{ __('weekly.delivered') }} | {{ $quantities->format($s['delivered'], scale: 0) }} | {{ $quantities->format($s['deliveredBefore'], scale: 0) }} | {{ $change($s['delivered']->base, $s['deliveredBefore']->base) }} |
| {{ __('weekly.trips') }} | {{ number_format($s['trips']) }} | {{ number_format($s['tripsBefore']) }} | {{ $change($s['trips'], $s['tripsBefore']) }} |
</x-mail::table>

@if ($s['finished']->isNotEmpty())
{{ __('weekly.finished_intro', ['count' => $s['finished']->count()]) }}

@foreach ($s['finished'] as $operation)
- **{{ $operation->reference }}**{{ $operation->vessel ? ' · '.$operation->vessel->name : '' }}@if ($showMoney && isset($s['finishedResults'][$operation->id])) — {{ __('weekly.result_line', ['result' => $s['finishedResults'][$operation->id]->result->format(), 'margin' => $s['finishedResults'][$operation->id]->marginPct !== null ? App\Support\Numbers\LocaleDecimalFormatter::number($s['finishedResults'][$operation->id]->marginPct, 2, app()->getLocale()).' %' : '—']) }}@endif

@endforeach
@endif

@if ($showMoney)
<x-mail::panel>
**{{ __('weekly.result') }}:** {{ $s['result']->format() }}<br>
**{{ __('weekly.demurrage') }}:** {{ $s['demurrage']->format() }}@if (count($s['onDemurrage']) > 0) ({{ trans_choice('weekly.on_demurrage', count($s['onDemurrage']), ['count' => count($s['onDemurrage'])]) }})@endif
</x-mail::panel>
@endif

## {{ __('weekly.sections.under_way') }}

@if ($s['underWay'] === [])
{{ __('weekly.none_under_way') }}
@else
@foreach ($s['underWay'] as $row)
@php
    $parts = array_filter([
        $row['operation']->status->label(),
        $row['progressPct'] !== null ? __('weekly.progress', ['pct' => $row['progressPct']->toScale(0, Brick\Math\RoundingMode::HalfUp)]) : null,
        $row['estimatedCompletion'] ? __('weekly.completion', ['time' => $row['estimatedCompletion']->setTimezone($zone)->format('d.m H:i')]) : null,
    ]);
@endphp
- **{{ $row['operation']->vessel?->name ?? $row['operation']->reference }}** ({{ $row['operation']->reference }}) — {{ implode(', ', $parts) }}@if ($row['behindRate']) — **{{ __('weekly.behind') }}**@endif

@endforeach
@endif

## {{ __('weekly.sections.attention') }}

@php
    $openExceptions = array_sum($s['exceptions']);
@endphp
- {{ trans_choice('weekly.exceptions', $openExceptions, ['count' => $openExceptions]) }}@if ($openExceptions > 0) ({{ collect(array_reverse(App\Domain\Anomaly\Enums\AnomalySeverity::cases()))->filter(fn ($sev) => ($s['exceptions'][$sev->value] ?? 0) > 0)->map(fn ($sev) => $sev->label().' '.$s['exceptions'][$sev->value])->implode(', ') }})@endif

@foreach ($s['timeBars'] as $bar)
- **{{ $bar['reference'] }}** — {{ $bar['days'] < 0 ? __('weekly.time_bar_missed', ['days' => abs($bar['days'])]) : __('weekly.time_bar', ['date' => $bar['due']->format('d.m.Y'), 'days' => $bar['days']]) }}@if ($showMoney && $bar['amount']) · {{ $bar['amount']->format() }}@endif

@endforeach
@if ($s['invoicesWaiting'] > 0)
- {{ trans_choice('weekly.invoices', $s['invoicesWaiting'], ['count' => $s['invoicesWaiting']]) }}
@endif

<x-mail::button :url="route('dashboard')">
{{ __('weekly.open') }}
</x-mail::button>

<small>{{ __('weekly.why', ['company' => $s['company']->name]) }}</small>
</x-mail::message>
