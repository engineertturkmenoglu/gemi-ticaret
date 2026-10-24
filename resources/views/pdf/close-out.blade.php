@extends('pdf.layout')

@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
@php
    use App\Support\Pdf\PdfFormat as F;
    $zone = $operation->dischargePort->zone();
    $q = fn ($quantity, int $scale = 3) => $quantity === null ? '—' : $quantities->format($quantity, scale: $scale);
    $signed = fn ($quantity) => $quantity === null ? '—' : ($quantity->base->isPositive() ? '+' : '').$quantities->format($quantity, scale: 3);
    $verdict = fn (?bool $within) => match ($within) {
        true => ['reconciliation.verdict.within', 'badge-ok'],
        false => ['reconciliation.verdict.outside', 'badge-warn'],
        null => ['reconciliation.verdict.unknown', 'badge-mute'],
    };
    $vessels = $operation->operationVessels->isNotEmpty()
        ? $operation->operationVessels->sortBy('sequence')->map(fn ($p) => $p->vessel->name.($p->vessel->imo_number ? ' · IMO '.$p->vessel->imo_number : ''))->implode(', ')
        : ($operation->vessel ? $operation->vessel->name.($operation->vessel->imo_number ? ' · IMO '.$operation->vessel->imo_number : '') : __('operations.no_vessel'));
@endphp

@section('content')
    {{-- 1. What this was --}}
    <div class="keep">
        <p class="section-note" style="margin: 0 0 8px 0;">{{ __('documents.pdf.close_out.lede') }}</p>
        <table class="two-col">
            <tr>
                <td>
                    <table class="facts">
                        <tr><td class="label">{{ __('operations.fields.reference') }}</td><td><strong>{{ $operation->reference }}</strong>@if ($operation->title) · {{ $operation->title }}@endif</td></tr>
                        <tr><td class="label">{{ __('operations.fields.status') }}</td><td>{{ $operation->status->label() }}</td></tr>
                        <tr><td class="label">{{ __('operations.fields.vessel') }}</td><td>{{ $vessels }}</td></tr>
                        <tr><td class="label">{{ __('operations.fields.commodity') }}</td><td>{{ $operation->commodity->name }}</td></tr>
                        <tr><td class="label">{{ __('documents.pdf.route') }}</td><td>{{ $operation->loadPort->name }} ({{ $operation->loadPort->unlocode }}) → {{ $operation->dischargePort->name }} ({{ $operation->dischargePort->unlocode }})</td></tr>
                    </table>
                </td>
                <td>
                    <table class="facts">
                        <tr><td class="label">{{ __('operations.fields.supplier') }}</td><td>{{ $operation->supplier?->name ?? '—' }}</td></tr>
                        <tr><td class="label">{{ __('operations.fields.buyer') }}</td><td>{{ $operation->buyer?->name ?? '—' }}</td></tr>
                        <tr><td class="label">{{ __('operations.fields.agent') }}</td><td>{{ $operation->agent?->name ?? '—' }}</td></tr>
                        <tr><td class="label">{{ __('operations.fields.bl_date') }}</td><td>{{ F::date($operation->bl_date) }}</td></tr>
                        <tr><td class="label">{{ __('operations.fields.eta_discharge') }}</td><td>{{ F::at($operation->eta_discharge, $zone) }} <span class="muted small">({{ $zone->getName() }})</span></td></tr>
                    </table>
                </td>
            </tr>
        </table>
    </div>

    @if ($operation->contracts->isNotEmpty())
        <div class="section keep">
            <h2 class="section-title">{{ __('documents.pdf.close_out.contracts') }}</h2>
            <table class="data">
                <thead><tr><th>{{ __('documents.pdf.reference') }}</th><th>{{ __('documents.pdf.type') }}</th><th>{{ __('documents.pdf.counterparty') }}</th><th class="num">{{ __('documents.pdf.price') }}</th></tr></thead>
                <tbody>
                    @foreach ($operation->contracts as $contract)
                        <tr>
                            <td><strong>{{ $contract->reference }}</strong></td>
                            <td>{{ $contract->contract_type->label() }}</td>
                            <td>{{ $contract->counterparty->name }}</td>
                            <td class="num">@if ($can['money'] && $contract->unitPrice()){{ $contract->unitPrice()->format() }} / {{ $contract->price_unit }}@elseif ($contract->price_formula){{ __('documents.pdf.formula') }}@else — @endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    {{-- 2. How it moved through its life --}}
    <div class="section keep">
        <h2 class="section-title">{{ __('documents.pdf.close_out.lifecycle') }}</h2>
        @if ($operation->statusChanges->isEmpty())
            <p class="empty">{{ __('documents.pdf.none') }}</p>
        @else
            <table class="data">
                <thead><tr><th style="width: 26%;">{{ __('operations.fields.status') }}</th><th style="width: 24%;">{{ __('documents.pdf.when') }}</th><th>{{ __('documents.pdf.by') }}</th><th>{{ __('operations.fields.reason') }}</th></tr></thead>
                <tbody>
                    @foreach ($operation->statusChanges as $change)
                        <tr><td>{{ $change->to_status->label() }}</td><td>{{ F::at($change->changed_at, $zone) }}</td><td>{{ $change->changedBy?->name ?? __('audit.system_actor') }}</td><td class="muted">{{ $change->reason ?? '' }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    {{-- 3. Where the cargo went --}}
    @if ($chain)
        <div class="section keep">
            <h2 class="section-title">{{ __('documents.pdf.close_out.quantities') }}</h2>
            <p class="section-note">{{ __('documents.pdf.close_out.quantities_help') }}</p>
            @if ($chain->isEmpty())
                <p class="empty">{{ __('documents.pdf.none') }}</p>
            @else
                <table class="data">
                    <thead><tr>
                        <th>{{ __('operations.fields.vessel') }}</th><th class="num">{{ __('documents.pdf.bl') }}</th><th class="num">{{ __('documents.pdf.port_net') }}</th>
                        <th class="num">{{ __('documents.pdf.site_net') }}</th><th class="num">{{ __('documents.pdf.ship_to_truck') }}</th><th class="num">{{ __('documents.pdf.truck_to_site') }}</th><th class="num">{{ __('documents.pdf.trips') }}</th>
                    </tr></thead>
                    <tbody>
                        @foreach ($chain->links as $link)
                            <tr>
                                <td><strong>{{ $link->vesselName ?? __('operations.vessels.unassigned') }}</strong><br><span class="muted small">{{ $link->referenceConfidence->label() }}</span></td>
                                <td class="num">{{ $q($link->reference) }}</td>
                                <td class="num">{{ $q($link->portNet) }}</td>
                                <td class="num">{{ $q($link->destinationNetDelivered) }}</td>
                                <td class="num {{ $link->shipToTruck()?->base->isNegative() ? 'warn' : '' }}">{{ $signed($link->shipToTruck()) }}<br><span class="small">{{ F::percent($link->shipToTruckPct(), 2, true) }}</span></td>
                                <td class="num {{ $link->truckToSite()->base->isNegative() ? 'warn' : '' }}">{{ $signed($link->truckToSite()) }}<br><span class="small">{{ F::percent($link->truckToSitePct(), 2, true) }}</span></td>
                                <td class="num">{{ $link->delivered }} / {{ $link->legs }}</td>
                            </tr>
                        @endforeach
                        @if ($chain->hasSeveralVessels())
                            <tr class="total">
                                <td>{{ __('documents.pdf.total') }}</td>
                                <td class="num">{{ $q($chain->reference()) }}</td>
                                <td class="num">{{ $q($chain->portNet()) }}</td>
                                <td class="num">{{ $q($chain->destinationNetDelivered()) }}</td>
                                <td class="num">—</td>
                                <td class="num">{{ $signed($chain->truckToSite()) }}</td>
                                <td class="num">{{ $chain->legs() }}</td>
                            </tr>
                        @endif
                    </tbody>
                </table>
            @endif
        </div>

        @if ($figures !== [])
            <div class="section keep">
                <h2 class="section-title">{{ __('documents.pdf.close_out.figures') }}</h2>
                <table class="data">
                    <thead><tr><th>{{ __('operations.fields.vessel') }}</th><th>{{ __('documents.pdf.figure') }}</th><th class="num">{{ __('documents.pdf.quantity') }}</th><th>{{ __('documents.pdf.when') }}</th><th>{{ __('documents.pdf.surveyor') }}</th><th>{{ __('reconciliation.confidence_label') }}</th></tr></thead>
                    <tbody>
                        @foreach ($figures as $row)
                            <tr>
                                <td>{{ $row['vessel'] }}</td>
                                <td>{{ $row['kind']?->label() ?? '—' }}</td>
                                <td class="num">{{ $q($row['measurement']->quantity()) }}</td>
                                <td>{{ F::at($row['measurement']->measured_at, $zone) }}</td>
                                <td>{{ $row['measurement']->surveyor?->name ?? '—' }}</td>
                                <td>{{ $row['measurement']->confidence->label() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    @endif

    {{-- 4. Does the quantity reconcile --}}
    @if ($reconciliation)
        <div class="section keep">
            <h2 class="section-title">{{ __('documents.pdf.close_out.reconciliation') }}</h2>
            @if ($reconciliation['unavailable'])
                <p class="empty">{{ __('reconciliation.unavailable', ['strategy' => __('reconciliation.strategies.'.$reconciliation['unavailable'])]) }}</p>
            @elseif (! $reconciliation['result'])
                <p class="empty">{{ __('reconciliation.missing_title') }}: {{ collect($reconciliation['missing'])->map(fn ($k) => __('reconciliation.missing.'.$k))->implode('; ') }}</p>
            @else
                @php
                    $result = $reconciliation['result'];
                    [$vKey, $vClass] = $verdict($result->withinTolerance);
                    $headline = $result->headline();
                @endphp
                <table class="stats">
                    <tr>
                        <td><div class="label">{{ __('reconciliation.variance') }}</div><div class="value {{ $result->isShortage() ? 'warn' : '' }}">{{ $signed($result->varianceAbs) }}</div><div class="sub">{{ F::percent($result->variancePct, 2, true) }}</div></td>
                        <td><div class="label">{{ __('reconciliation.reference') }}</div><div class="value">{{ $q($result->reference) }}</div><div class="sub">{{ __('reconciliation.comparisons.'.($headline?->key ?? 'outturn_vs_bl')) }}</div></td>
                        <td><div class="label">{{ __('reconciliation.allowed_shortage') }}</div><div class="value">{{ $headline?->tolerance ? $q($headline->tolerance->allowedShortage) : '—' }}</div><div class="sub"><span class="badge {{ $vClass }}">{{ __($vKey) }}</span> · {{ $result->stage->label() }}</div></td>
                        @if ($can['money'])
                            <td><div class="label">{{ __('reconciliation.exposure') }}</div><div class="value">{{ $result->financialExposure?->format() ?? '—' }}</div><div class="sub">{{ __('reconciliation.confidence_label') }}: {{ $result->confidence->label() }}</div></td>
                        @endif
                    </tr>
                </table>
                <table class="data" style="margin-top: 8px;">
                    <thead><tr><th>{{ __('reconciliation.link') }}</th><th class="num">{{ __('reconciliation.reference') }}</th><th class="num">{{ __('reconciliation.observed') }}</th><th class="num">{{ __('reconciliation.variance') }}</th><th>{{ __('reconciliation.verdict_label') }}</th></tr></thead>
                    <tbody>
                        @foreach ($result->comparisons as $comparison)
                            @php
                                [$ck, $cc] = $verdict($comparison->withinTolerance);
                            @endphp
                            <tr>
                                <td>{{ __('reconciliation.comparisons.'.$comparison->key) }}<br><span class="muted small">{{ __('reconciliation.basis.'.$comparison->basis) }} · {{ $comparison->confidence->label() }}</span></td>
                                <td class="num">{{ $q($comparison->reference) }}</td>
                                <td class="num">{{ $q($comparison->observed) }}</td>
                                <td class="num {{ $comparison->variance->base->isNegative() ? 'warn' : '' }}">{{ $signed($comparison->variance) }}<br><span class="small">{{ F::percent($comparison->variancePct, 2, true) }}</span></td>
                                <td><span class="badge {{ $cc }}">{{ __($ck) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @foreach ($result->notes as $note)
                    <p class="muted small" style="margin-top: 4px;">• {{ __('reconciliation.notes.'.$note) }}</p>
                @endforeach
            @endif
        </div>
    @endif

    {{-- 5. How the laytime ran --}}
    @if ($laytime)
        <div class="section keep">
            <h2 class="section-title">{{ __('documents.pdf.close_out.laytime') }}</h2>
            @if (! $laytime['result'])
                <p class="empty">{{ __('laytime.missing_title') }}: {{ collect($laytime['missing'])->map(fn ($k) => __('laytime.missing.'.$k))->implode('; ') }}</p>
            @else
                @php
                    $lt = $laytime['result'];
                @endphp
                <table class="stats">
                    <tr>
                        <td><div class="label">{{ __('laytime.allowed') }}</div><div class="value">{{ F::duration($lt->allowedMinutes) }}</div><div class="sub">{{ $laytime['loaded']->contract->reference }} · {{ $laytime['loaded']->inputs->basis->label() }}</div></td>
                        <td><div class="label">{{ __('laytime.used') }}</div><div class="value">{{ F::duration($lt->usedMinutes) }}</div><div class="sub">{{ __('laytime.excepted_total', ['duration' => F::duration($lt->exceptedMinutes)]) }}</div></td>
                        <td><div class="label">{{ __('laytime.demurrage') }}</div><div class="value {{ $lt->demurrageMinutes > 0 ? 'neg' : '' }}">{{ $lt->demurrageMinutes > 0 ? ($lt->demurrage?->format() ?? '—') : '—' }}</div><div class="sub">{{ F::duration($lt->demurrageMinutes) }}</div></td>
                        <td><div class="label">{{ __('laytime.despatch') }}</div><div class="value {{ $lt->despatchMinutes > 0 ? 'pos' : '' }}">{{ $lt->despatchMinutes > 0 ? ($lt->despatch?->format() ?? '—') : '—' }}</div><div class="sub">{{ $lt->stage->label() }}</div></td>
                    </tr>
                </table>
                @if ($laytime['overrides']->isNotEmpty())
                    <p class="callout">{{ __('documents.pdf.overrides_note', ['count' => $laytime['overrides']->count()]) }}
                        @foreach ($laytime['overrides'] as $override)
                            <br>• {{ $override->field->label() }}@if ($override->sofEvent) ({{ $override->sofEvent->type->label() }})@endif — {{ $override->reason }} <span class="muted">({{ $override->createdBy?->name }})</span>
                        @endforeach
                    </p>
                @endif
            @endif
        </div>
    @endif

    {{-- 6. What it cost and made --}}
    @if ($can['money'] && $costs)
        <div class="section keep">
            <h2 class="section-title">{{ __('documents.pdf.close_out.costs') }}</h2>
            @if ($costs['byCategory'] === [])
                <p class="empty">{{ __('finance.no_costs') }}</p>
            @else
                <table class="data">
                    <thead><tr><th>{{ __('documents.pdf.category') }}</th><th class="num">{{ __('documents.pdf.original') }}</th><th class="num">{{ __('documents.pdf.in_currency', ['currency' => $currency]) }}</th></tr></thead>
                    <tbody>
                        @foreach ($costs['byCategory'] as $row)
                            <tr>
                                <td>{{ $row['category']->label() }}@if ($row['category']->isCredit()) <span class="badge badge-ok">{{ __('documents.pdf.credit') }}</span>@endif</td>
                                <td class="num">{{ collect($row['currencies'])->map(fn ($amount, $code) => App\Domain\Money\ValueObjects\Money::of($amount, $code)->format())->implode(' + ') }}</td>
                                <td class="num">{{ $row['converted']?->format() ?? __('documents.pdf.no_rate') }}</td>
                            </tr>
                        @endforeach
                        <tr class="total"><td>{{ __('documents.pdf.net_costs') }}</td><td></td><td class="num">{{ $costs['totalConverted']->format() }}</td></tr>
                    </tbody>
                </table>
            @endif
        </div>
    @endif

    @if ($can['money'] && $pnl)
        <div class="section keep">
            <h2 class="section-title">{{ __('documents.pdf.close_out.pnl') }}</h2>
            <p class="section-note">{{ __('documents.pdf.close_out.pnl_help', ['date' => F::date($pnl->asOf)]) }}</p>
            <table class="stats">
                <tr>
                    <td><div class="label">{{ __('finance.pnl.revenue') }}</div><div class="value">{{ $pnl->revenue->format() }}</div></td>
                    <td><div class="label">{{ __('finance.pnl.costs') }}</div><div class="value">{{ $pnl->cost->format() }}</div><div class="sub">{{ __('finance.pnl.credits', ['amount' => $pnl->credit->format()]) }}</div></td>
                    <td><div class="label">{{ __('finance.pnl.result') }}</div><div class="value {{ $pnl->result->amount->isNegative() ? 'neg' : 'pos' }}">{{ $pnl->result->format() }}</div><div class="sub">{{ $pnl->marginPct !== null ? __('finance.pnl.margin', ['pct' => F::decimal($pnl->marginPct)]) : '' }}</div></td>
                    <td><div class="label">{{ __('finance.pnl.fx_line') }}</div><div class="value {{ $pnl->fxEffect->amount->isNegative() ? 'neg' : '' }}">{{ $pnl->fxEffect->format() }}</div><div class="sub">{{ __('finance.pnl.result_closing') }}: {{ $pnl->resultAtClosing->format() }}</div></td>
                </tr>
            </table>
            @if ($pnl->unconverted !== [])
                <p class="callout">{{ __('documents.pdf.unconverted', ['count' => count($pnl->unconverted)]) }}
                    @foreach ($pnl->unconverted as $line)
                        <br>• {{ $line->label }} — {{ $line->original->format() }} ({{ F::date($line->on) }})
                    @endforeach
                </p>
            @endif
        </div>
    @endif

    {{-- 7. What is still being chased --}}
    @if ($can['claims'])
        <div class="section keep">
            <h2 class="section-title">{{ __('documents.pdf.close_out.claims') }}</h2>
            @if ($claims->isEmpty())
                <p class="empty">{{ __('cases.none') }}</p>
            @else
                <table class="data">
                    <thead><tr><th>{{ __('documents.pdf.reference') }}</th><th>{{ __('cases.fields.type') }}</th><th>{{ __('cases.fields.status') }}</th><th class="num">{{ __('cases.fields.amount_claimed') }}</th><th class="num">{{ __('cases.fields.amount_agreed') }}</th><th class="num">{{ __('cases.fields.amount_recovered') }}</th><th>{{ __('cases.fields.time_bar_on') }}</th></tr></thead>
                    <tbody>
                        @foreach ($claims as $case)
                            <tr>
                                <td><strong>{{ $case->reference }}</strong><br><span class="muted small">{{ $case->direction->label() }} · {{ $case->counterparty?->name ?? '—' }}</span></td>
                                <td>{{ $case->type->label() }}</td>
                                <td>{{ $case->status->label() }}</td>
                                <td class="num">{{ $case->claimed()?->format() ?? '—' }}</td>
                                <td class="num">{{ $case->agreed()?->format() ?? '—' }}</td>
                                <td class="num pos">{{ $case->recovered()->amount->isPositive() ? $case->recovered()->format() : '—' }}</td>
                                <td>{{ F::date($case->time_bar_on) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endif

    @if ($exceptions)
        <div class="section keep">
            <h2 class="section-title">{{ __('documents.pdf.close_out.exceptions') }}</h2>
            <p class="section-note">{{ __('documents.pdf.exceptions_summary', ['total' => $exceptions['total'], 'open' => $exceptions['open']->count(), 'resolved' => $exceptions['resolved']]) }}
                @foreach (array_reverse(App\Domain\Anomaly\Enums\AnomalySeverity::cases()) as $severity)
                    @if (($exceptions['bySeverity'][$severity->value] ?? 0) > 0) · {{ $severity->label() }} {{ $exceptions['bySeverity'][$severity->value] }}@endif
                @endforeach
            </p>
            @if ($exceptions['open']->isNotEmpty())
                <table class="data">
                    <thead><tr><th style="width: 14%;">{{ __('documents.pdf.severity') }}</th><th style="width: 28%;">{{ __('documents.pdf.rule') }}</th><th>{{ __('documents.pdf.detail') }}</th></tr></thead>
                    <tbody>
                        @foreach ($exceptions['open']->take(15) as $anomaly)
                            <tr>
                                <td><span class="badge {{ in_array($anomaly->severity->value, ['critical', 'high'], true) ? 'badge-bad' : 'badge-warn' }}">{{ $anomaly->severity->label() }}</span></td>
                                <td>{{ $anomaly->rule->label() }}</td>
                                <td class="small">{{ $anomaly->description() }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
                @if ($exceptions['open']->count() > 15)<p class="muted small" style="margin-top: 3px;">{{ __('documents.pdf.and_more', ['count' => $exceptions['open']->count() - 15]) }}</p>@endif
            @endif
        </div>
    @endif

    @if ($can['documents'])
        <div class="section">
            <h2 class="section-title">{{ __('documents.pdf.close_out.documents') }}</h2>
            @if ($documents->isEmpty())
                <p class="empty">{{ __('documents.empty') }}</p>
            @else
                <table class="data">
                    <thead><tr><th>{{ __('documents.fields.title') }}</th><th>{{ __('documents.fields.document_type') }}</th><th>{{ __('documents.pdf.when') }}</th><th>SHA-256</th></tr></thead>
                    <tbody>
                        @foreach ($documents as $document)
                            <tr>
                                <td>{{ $document->title }}</td>
                                <td>{{ $document->document_type->label() }}</td>
                                <td>{{ F::at($document->created_at, $zone) }}</td>
                                <td class="mono">{{ substr($document->sha256, 0, 16) }}…</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endif
@endsection
