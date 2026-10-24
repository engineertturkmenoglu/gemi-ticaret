@extends('pdf.layout')

@php
    use App\Domain\Cases\Enums\CaseNoteKind;
    use App\Support\Pdf\PdfFormat as F;
    $zone = $case->operation->dischargePort->zone();
    $payable = $case->direction === App\Domain\Cases\Enums\ClaimDirection::Payable;
@endphp

@section('content')
    <p class="section-note" style="margin: 0 0 8px 0;">{{ __($payable ? 'documents.pdf.pack.lede_payable' : 'documents.pdf.pack.lede') }}</p>

    <table class="two-col keep">
        <tr>
            <td>
                <table class="facts">
                    <tr><td class="label">{{ __('documents.pdf.reference') }}</td><td><strong>{{ $case->reference }}</strong></td></tr>
                    <tr><td class="label">{{ __('cases.fields.title') }}</td><td>{{ $case->title }}</td></tr>
                    <tr><td class="label">{{ __('cases.fields.type') }}</td><td>{{ $case->type->label() }} · {{ $case->direction->label() }}</td></tr>
                    <tr><td class="label">{{ __('cases.fields.status') }}</td><td>{{ $case->status->label() }}</td></tr>
                </table>
            </td>
            <td>
                <table class="facts">
                    <tr><td class="label">{{ __('cases.fields.counterparty') }}</td><td><strong>{{ $case->counterparty?->name ?? '—' }}</strong></td></tr>
                    <tr><td class="label">{{ __('documents.pdf.operation') }}</td><td>{{ $case->operation->reference }}@if ($case->operation->vessel) · {{ $case->operation->vessel->name }}@endif</td></tr>
                    <tr><td class="label">{{ __('documents.pdf.contract') }}</td><td>{{ $case->contract?->reference ?? '—' }}</td></tr>
                    <tr><td class="label">{{ __('cases.fields.owner') }}</td><td>{{ $case->owner?->name ?? '—' }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="section keep">
        <table class="stats">
            <tr>
                <td><div class="label">{{ __('cases.fields.amount_detected') }}</div><div class="value">{{ $case->detected()?->format() ?? '—' }}</div>@if ($case->quantity())<div class="sub">{{ app(App\Domain\Measurement\Services\QuantityFormatter::class)->format($case->quantity(), scale: 3) }}</div>@endif</td>
                <td><div class="label">{{ __('cases.fields.amount_claimed') }}</div><div class="value">{{ $case->claimed()?->format() ?? '—' }}</div>@if ($case->submitted_at)<div class="sub">{{ __('documents.pdf.pack.submitted', ['date' => F::date($case->submitted_at)]) }}</div>@endif</td>
                <td><div class="label">{{ __('cases.fields.amount_agreed') }}</div><div class="value">{{ $case->agreed()?->format() ?? '—' }}</div>@if ($case->agreed_on)<div class="sub">{{ F::date($case->agreed_on) }}</div>@endif</td>
                <td><div class="label">{{ $payable ? __('cases.fields.amount_paid') : __('cases.fields.amount_recovered') }}</div><div class="value pos">{{ $case->recovered()->format() }}</div></td>
                <td><div class="label">{{ __('cases.fields.time_bar_on') }}</div><div class="value {{ $daysLeft !== null && $daysLeft <= 14 ? 'neg' : '' }}">{{ F::date($case->time_bar_on) }}</div>@if ($daysLeft !== null)<div class="sub">{{ __('cases.days_left', ['days' => $daysLeft]) }}</div>@endif</td>
            </tr>
        </table>
        @if ($case->description)
            <p style="margin-top: 8px;">{{ $case->description }}</p>
        @endif
    </div>

    @if ($checklist !== [])
        <div class="section keep">
            <h2 class="section-title">{{ __('cases.checklist_title') }}</h2>
            <table class="data">
                <tbody>
                    @foreach ($checklist as $item)
                        <tr><td style="width: 22px;"><span class="badge {{ $item['present'] ? 'badge-ok' : 'badge-bad' }}">{{ $item['present'] ? '✓' : '!' }}</span></td><td>{{ __('cases.checklist.'.$item['key']) }}</td><td class="muted small">{{ $item['present'] ? __('documents.pdf.pack.present') : __('documents.pdf.pack.missing') }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <div class="section keep">
        <h2 class="section-title">{{ __('cases.evidence_title') }}</h2>
        @if ($case->evidence->isEmpty())
            <p class="empty">{{ __('cases.no_evidence') }}</p>
        @else
            <table class="data">
                <thead><tr><th style="width: 4%;">#</th><th style="width: 24%;">{{ __('documents.pdf.type') }}</th><th>{{ __('documents.pdf.detail') }}</th><th style="width: 18%;">{{ __('documents.pdf.when') }}</th></tr></thead>
                <tbody>
                    @foreach ($case->evidence as $i => $item)
                        <tr>
                            <td class="muted">{{ $i + 1 }}</td>
                            <td>{{ __('cases.evidence_types.'.$item->evidence_type) }}</td>
                            <td>@if ($item->subject) @include('cases.partials.evidence-label', ['subject' => $item->subject]) @else — @endif @if ($item->note)<br><span class="muted small">{{ $item->note }}</span>@endif</td>
                            <td>{{ F::at($item->created_at, $zone) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="section">
        <h2 class="section-title">{{ __('documents.pdf.pack.correspondence') }}</h2>
        @if ($case->notes->isEmpty())
            <p class="empty">{{ __('documents.pdf.none') }}</p>
        @else
            <table class="data">
                <thead><tr><th style="width: 13%;">{{ __('cases.fields.occurred_on') }}</th><th style="width: 22%;">{{ __('cases.fields.kind') }}</th><th>{{ __('cases.fields.body') }}</th><th style="width: 16%;">{{ __('documents.pdf.by') }}</th></tr></thead>
                <tbody>
                    @foreach ($case->notes->sortBy(fn ($n) => [$n->occurred_on, $n->id]) as $note)
                        <tr>
                            <td>{{ F::date($note->occurred_on) }}</td>
                            <td>{{ $note->kind->label() }}@if ($note->direction) <span class="muted small">({{ __('cases.directions.'.$note->direction) }})</span>@endif @if ($note->external_reference)<br><span class="muted small">{{ $note->external_reference }}</span>@endif</td>
                            <td>
                                @if ($note->kind === CaseNoteKind::StatusChange)
                                    {{ __('cases.status_line', ['from' => $note->from_status?->label(), 'to' => $note->to_status?->label()]) }}
                                @elseif ($note->kind === CaseNoteKind::Recovery)
                                    <strong class="pos">{{ __($payable ? 'cases.payment_line' : 'cases.recovery_line', ['amount' => $note->money()?->format()]) }}</strong>
                                @elseif ($note->kind === CaseNoteKind::Agreement)
                                    <strong>{{ __('cases.agreement_line', ['amount' => $note->money()?->format()]) }}</strong>
                                @endif
                                @if ($note->body)<div class="small">{!! nl2br(e($note->body)) !!}</div>@endif
                            </td>
                            <td>{{ $note->user?->name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    <div class="section keep">
        <h2 class="section-title">{{ __('documents.pdf.pack.enclosed') }}</h2>
        @if ($documents->isEmpty())
            <p class="empty">{{ __('documents.empty') }}</p>
        @else
            <table class="data">
                <thead><tr><th>{{ __('documents.fields.title') }}</th><th>{{ __('documents.fields.document_type') }}</th><th>{{ __('documents.pdf.pack.file_name') }}</th><th>SHA-256</th></tr></thead>
                <tbody>
                    @foreach ($documents as $document)
                        <tr>
                            <td>{{ $document->title }}</td>
                            <td>{{ $document->document_type->label() }}</td>
                            <td class="small">{{ $document->original_filename }}</td>
                            <td class="mono">{{ substr($document->sha256, 0, 16) }}…</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            <p class="muted small" style="margin-top: 4px;">{{ __('documents.pdf.pack.hash_note') }}</p>
        @endif
    </div>
@endsection
