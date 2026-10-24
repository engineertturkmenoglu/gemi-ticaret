@extends('pdf.layout')

@php
    use App\Support\Pdf\PdfFormat as F;
    $contract = $loaded->contract;
    $inputs = $loaded->inputs;
    $zone = $inputs->zone;
    $reasonLabel = function (string $code) use ($loaded): string {
        if (in_array($code, ['sunday', 'saturday', 'holiday'], true)) {
            return __('laytime.calendar.'.$code);
        }
        if (str_starts_with($code, 'manual:')) {
            $override = collect($loaded->overrides)->first(fn ($o) => 'manual:'.$o->ulid === $code);

            return $override ? (string) ($override->new_value['label'] ?? __('laytime.manual')) : __('laytime.manual');
        }
        $type = collect($loaded->sofPeriods)->first(fn ($p) => $p['event']->type->code === $code)['event']->type ?? null;

        return $type ? $type->label() : $code;
    };
    $kindClass = ['before_laytime' => 'badge-mute', 'counting' => 'badge-info', 'excepted' => 'badge-ok', 'demurrage' => 'badge-bad'];
@endphp

@section('content')
    <p class="section-note" style="margin: 0 0 8px 0;">{{ __('documents.pdf.statement.lede', ['port' => $port->name, 'zone' => $zone->getName()]) }}</p>

    <table class="two-col keep">
        <tr>
            <td>
                <h2 class="section-title">{{ __('documents.pdf.statement.parties') }}</h2>
                <table class="facts">
                    <tr><td class="label">{{ __('operations.fields.vessel') }}</td><td><strong>{{ $operation->vessel?->name ?? '—' }}</strong>@if ($operation->vessel?->imo_number) · IMO {{ $operation->vessel->imo_number }}@endif</td></tr>
                    <tr><td class="label">{{ __('documents.pdf.contract') }}</td><td>{{ $contract->reference }} · {{ $contract->contract_type->label() }}</td></tr>
                    <tr><td class="label">{{ __('documents.pdf.counterparty') }}</td><td>{{ $contract->counterparty->name }}</td></tr>
                    <tr><td class="label">{{ __('operations.fields.commodity') }}</td><td>{{ $operation->commodity->name }}</td></tr>
                    <tr><td class="label">{{ __('documents.pdf.port') }}</td><td>{{ $port->name }} ({{ $port->unlocode }}) · {{ $side->label() }}</td></tr>
                </table>
            </td>
            <td>
                <h2 class="section-title">{{ __('documents.pdf.statement.terms') }}</h2>
                <table class="facts">
                    <tr><td class="label">{{ __('documents.pdf.statement.basis') }}</td><td>{{ $inputs->basis->label() }}</td></tr>
                    <tr><td class="label">{{ __('documents.pdf.statement.allowance') }}</td><td>
                        @if ($inputs->allowance->fixedHours !== null)
                            {{ __('documents.pdf.statement.fixed_hours', ['hours' => $inputs->allowance->fixedHours]) }}
                        @elseif ($inputs->allowance->quantity && $inputs->allowance->ratePerDay)
                            {{ __('documents.pdf.statement.at_rate', ['quantity' => app(App\Domain\Measurement\Services\QuantityFormatter::class)->format($inputs->allowance->quantity, scale: 3), 'rate' => app(App\Domain\Measurement\Services\QuantityFormatter::class)->format($inputs->allowance->ratePerDay, scale: 0)]) }}
                        @endif
                        = {{ F::duration($inputs->allowance->minutes()) }}
                    </td></tr>
                    <tr><td class="label">{{ __('laytime.override_fields.notice_hours') }}</td><td>{{ $inputs->noticeHours }} h</td></tr>
                    <tr><td class="label">{{ __('documents.pdf.statement.demurrage_rate') }}</td><td>{{ $inputs->demurrageRatePerDay?->format() ?? '—' }} / {{ __('documents.pdf.statement.per_day') }}</td></tr>
                    <tr><td class="label">{{ __('documents.pdf.statement.despatch_rate') }}</td><td>{{ $inputs->despatchRatePerDay?->format() ?? '—' }} / {{ __('documents.pdf.statement.per_day') }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="section keep">
        <h2 class="section-title">{{ __('documents.pdf.statement.facts') }}</h2>
        <table class="data">
            <thead><tr><th style="width: 50%;">{{ __('documents.pdf.statement.event') }}</th><th>{{ __('documents.pdf.statement.local_time', ['zone' => $zone->getName()]) }}</th></tr></thead>
            <tbody>
                <tr><td>{{ App\Domain\Laytime\Enums\LaytimeOverrideField::NorTenderedAt->label() }}</td><td>{{ F::at($inputs->norTenderedAt, $zone) }}</td></tr>
                <tr><td>{{ __('documents.pdf.statement.notice_expires') }}</td><td>{{ $inputs->norTenderedAt ? F::at($inputs->norTenderedAt->addHours($inputs->noticeHours), $zone) : '—' }}</td></tr>
                <tr><td>{{ App\Domain\Laytime\Enums\LaytimeOverrideField::CommencedAt->label() }}</td><td>{{ F::at($inputs->commencedAt, $zone) }}</td></tr>
                <tr><td><strong>{{ __('laytime.commencement') }}</strong></td><td><strong>{{ F::at($result->laytimeCommencedAt, $zone) }}</strong></td></tr>
                <tr><td>{{ App\Domain\Laytime\Enums\LaytimeOverrideField::CompletedAt->label() }}</td><td>{{ F::at($inputs->completedAt, $zone) }}@if (! $inputs->completedAt) <span class="muted small">({{ __('documents.pdf.statement.running', ['time' => F::at($result->endedAt, $zone)]) }})</span>@endif</td></tr>
                @if ($result->laytimeExpiredAt)
                    <tr><td><strong>{{ __('laytime.expired_at') }}</strong></td><td class="neg"><strong>{{ F::at($result->laytimeExpiredAt, $zone) }}</strong></td></tr>
                @endif
            </tbody>
        </table>
    </div>

    <div class="section">
        <h2 class="section-title">{{ __('documents.pdf.statement.time_sheet') }}</h2>
        <p class="section-note">{{ __('documents.pdf.statement.time_sheet_help') }}</p>
        <table class="data">
            <thead><tr><th>{{ __('laytime.from') }}</th><th>{{ __('laytime.to') }}</th><th class="num">{{ __('laytime.duration_label') }}</th><th>{{ __('laytime.kind') }}</th><th>{{ __('laytime.why') }}</th><th class="num">{{ __('documents.pdf.statement.running_total') }}</th></tr></thead>
            <tbody>
                @php
                    $running = 0;
                @endphp
                @foreach ($result->segments as $segment)
                    @php
                        if (in_array($segment->kind->value, ['counting', 'demurrage'], true)) {
                            $running += $segment->minutes();
                        }
                    @endphp
                    <tr>
                        <td class="nowrap">{{ F::at($segment->from, $zone) }}</td>
                        <td class="nowrap">{{ F::at($segment->to, $zone) }}</td>
                        <td class="num">{{ F::duration($segment->minutes()) }}</td>
                        <td><span class="badge {{ $kindClass[$segment->kind->value] }}">{{ $segment->kind->label() }}</span></td>
                        <td class="small">{{ implode(', ', array_map($reasonLabel, $segment->reasons)) }}</td>
                        <td class="num">{{ in_array($segment->kind->value, ['counting', 'demurrage'], true) ? F::duration($running) : '' }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($loaded->overrides !== [])
        <div class="section keep">
            <h2 class="section-title">{{ __('documents.pdf.statement.overrides') }}</h2>
            <table class="data">
                <thead><tr><th style="width: 28%;">{{ __('laytime.fields.field') }}</th><th>{{ __('laytime.fields.reason') }}</th><th style="width: 22%;">{{ __('documents.pdf.by') }}</th></tr></thead>
                <tbody>
                    @foreach ($loaded->overrides as $override)
                        <tr>
                            <td>{{ $override->field->label() }}@if ($override->sofEvent)<br><span class="muted small">{{ $override->sofEvent->type->label() }}</span>@endif</td>
                            <td>{{ $override->reason }}</td>
                            <td>{{ $override->createdBy?->name ?? '—' }}<br><span class="muted small">{{ F::at($override->created_at, $zone) }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="section keep">
        <h2 class="section-title">{{ __('documents.pdf.statement.result') }}</h2>
        <table class="stats">
            <tr>
                <td><div class="label">{{ __('laytime.allowed') }}</div><div class="value">{{ F::duration($result->allowedMinutes) }}</div></td>
                <td><div class="label">{{ __('laytime.used') }}</div><div class="value">{{ F::duration($result->usedMinutes) }}</div><div class="sub">{{ __('laytime.excepted_total', ['duration' => F::duration($result->exceptedMinutes)]) }}</div></td>
                @if ($result->demurrageMinutes > 0)
                    <td><div class="label">{{ __('laytime.demurrage') }}</div><div class="value neg">{{ $result->demurrage?->format() ?? '—' }}</div><div class="sub">{{ F::duration($result->demurrageMinutes) }} × {{ $inputs->demurrageRatePerDay?->format() ?? '—' }} / {{ __('documents.pdf.statement.per_day') }}</div></td>
                @elseif ($result->despatchMinutes > 0)
                    <td><div class="label">{{ __('laytime.despatch') }}</div><div class="value pos">{{ $result->despatch?->format() ?? '—' }}</div><div class="sub">{{ F::duration($result->despatchMinutes) }} × {{ $inputs->despatchRatePerDay?->format() ?? '—' }} / {{ __('documents.pdf.statement.per_day') }}</div></td>
                @else
                    <td><div class="label">{{ __('laytime.remaining') }}</div><div class="value">{{ F::duration($result->remainingMinutes) }}</div></td>
                @endif
                <td><div class="label">{{ __('documents.pdf.statement.stage') }}</div><div class="value" style="font-size: 10pt;">{{ $result->stage->label() }}</div><div class="sub">{{ __('reconciliation.confidence_label') }}: {{ $result->confidence->label() }}</div></td>
            </tr>
        </table>
        @foreach ($result->notes as $note)
            <p class="muted small" style="margin-top: 4px;">• {{ __('laytime.notes.'.$note) }}</p>
        @endforeach
        <p class="muted small" style="margin-top: 8px;">{{ __('documents.pdf.statement.fingerprint', ['fingerprint' => substr($result->fingerprint(), 0, 16), 'engine' => $result->engineVersion]) }}</p>
    </div>

    <table style="width: 100%; margin-top: 34px; border-collapse: collapse;" class="keep">
        <tr>
            <td style="width: 45%; border-top: 0.8px solid #94a3b8; padding-top: 4px; font-size: 7.4pt; color: #64748b;">{{ __('documents.pdf.statement.signed_for', ['party' => $pdfMeta['company']]) }}</td>
            <td style="width: 10%;"></td>
            <td style="width: 45%; border-top: 0.8px solid #94a3b8; padding-top: 4px; font-size: 7.4pt; color: #64748b;">{{ __('documents.pdf.statement.signed_for', ['party' => $contract->counterparty->name]) }}</td>
        </tr>
    </table>
@endsection
