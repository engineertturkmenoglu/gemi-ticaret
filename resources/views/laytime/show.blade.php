@php
    use App\Domain\Laytime\Enums\LaytimeOverrideField as Field;
    use App\Domain\Laytime\Enums\LaytimeSegmentKind as Kind;
    $port = $operation->portFor($side);
    $zone = $port->zone();
    $local = fn (?Carbon\CarbonImmutable $t) => $t?->setTimezone($zone)->format('d.m.Y H:i') ?? '—';
    $duration = function (int $minutes): string {
        $days = intdiv($minutes, 1440);
        $hours = intdiv($minutes % 1440, 60);
        return __('laytime.duration', ['days' => $days, 'hours' => str_pad((string) $hours, 2, '0', STR_PAD_LEFT), 'minutes' => str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT)]);
    };
    $reasonLabel = function (string $code) use ($loaded): string {
        if (in_array($code, ['sunday', 'saturday', 'holiday'], true)) {
            return __('laytime.calendar.'.$code);
        }
        if (str_starts_with($code, 'manual:')) {
            $override = collect($loaded?->overrides ?? [])->first(fn ($o) => 'manual:'.$o->ulid === $code);
            return $override ? (string) ($override->new_value['label'] ?? __('laytime.manual')) : __('laytime.manual');
        }
        $type = collect($loaded?->sofPeriods ?? [])->first(fn ($p) => $p['event']->type->code === $code)['event']->type ?? null;
        return $type ? $type->label() : $code;
    };
    $kindClass = [
        'before_laytime' => 'bg-slate-100 text-slate-700',
        'counting' => 'bg-sky-50 text-sky-900',
        'excepted' => 'bg-emerald-50 text-emerald-800',
        'demurrage' => 'bg-red-50 text-red-800',
    ];
    $canOverride = auth()->user()?->can('override', [App\Models\LaytimeCalculation::class, $operation]);
    $field = 'mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 text-base shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 sm:text-sm';
    $time = app(App\Domain\Time\Services\DisplayTime::class);
@endphp
<x-layouts.app :title="__('laytime.title').' · '.$operation->reference">
    <x-operation-nav :operation="$operation" current="laytime" />

    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <p class="text-sm text-slate-600">{{ __('laytime.subtitle', ['port' => $port->name, 'zone' => $port->timezone]) }}</p>
        </div>
        @if ($result)
            @can('exportStatement', [App\Models\LaytimeCalculation::class, $operation])
                <x-button variant="secondary" class="self-start" :href="route('operations.laytime.statement', $operation)" data-laytime-statement><svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10.75 2.75a.75.75 0 0 0-1.5 0v8.614L6.295 8.235a.75.75 0 1 0-1.09 1.03l4.25 4.5a.75.75 0 0 0 1.09 0l4.25-4.5a.75.75 0 0 0-1.09-1.03l-2.955 3.129V2.75Z"/><path d="M3.5 12.75a.75.75 0 0 0-1.5 0v2.5A2.75 2.75 0 0 0 4.75 18h10.5A2.75 2.75 0 0 0 18 15.25v-2.5a.75.75 0 0 0-1.5 0v2.5c0 .69-.56 1.25-1.25 1.25H4.75c-.69 0-1.25-.56-1.25-1.25v-2.5Z"/></svg>{{ __('documents.pdf.download_statement') }}</x-button>
            @endcan
            @can('calculate', [App\Models\LaytimeCalculation::class, $operation])
                <form method="POST" action="{{ route('operations.laytime.calculate', $operation) }}" class="flex flex-wrap items-end gap-2">
                    @csrf
                    @if ($result->demurrage?->currency !== $reportingCurrency && ($result->demurrage || $result->despatch))
                        <div class="w-44">
                            <x-input name="exchange_rate" inputmode="decimal" :label="__('laytime.fields.exchange_rate', ['currency' => $reportingCurrency])" :hint="__('laytime.hints.exchange_rate')" optional />
                        </div>
                    @endif
                    <x-button data-save-laytime>{{ __('laytime.save') }}</x-button>
                </form>
            @endcan
        @endif
    </div>

    @foreach (['laytime', 'reason', 'at', 'hours', 'event', 'from', 'to', 'label', 'override'] as $key)
        @error($key)<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror
    @endforeach

    @if (! $result)
        <x-card :title="__('laytime.missing_title')">
            <ul class="list-inside list-disc text-sm text-slate-700" data-laytime-missing>
                @foreach ($missing as $key)<li>{{ __('laytime.missing.'.$key) }}</li>@endforeach
            </ul>
        </x-card>
    @else
        <section class="rounded-xl border bg-white p-4 shadow-sm {{ $result->isOnDemurrage() ? 'border-red-300' : 'border-slate-200' }}" data-laytime-summary data-stage="{{ $result->stage->value }}">
            <div class="flex flex-wrap items-center gap-2">
                <span class="rounded-full bg-brand-50 px-2 py-0.5 text-xs font-semibold text-brand-700 ring-1 ring-inset ring-brand-200">{{ $result->stage->label() }}</span>
                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs">{{ $loaded->contract->reference }} · {{ $loaded->inputs->basis->label() }}</span>
                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs">{{ __('reconciliation.confidence_label') }}: {{ $result->confidence->label() }}</span>
                @if ($loaded->overrides !== [])<span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs text-amber-900" data-overrides-active>{{ __('laytime.overrides_active', ['count' => count($loaded->overrides)]) }}</span>@endif
            </div>
            <dl class="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-5">
                <div><dt class="text-xs text-slate-500">{{ __('laytime.allowed') }}</dt><dd class="text-lg font-semibold" data-allowed>{{ $duration($result->allowedMinutes) }}</dd></div>
                <div><dt class="text-xs text-slate-500">{{ __('laytime.used') }}</dt><dd class="text-lg font-semibold" data-used>{{ $duration($result->usedMinutes) }}</dd><dd class="text-xs text-slate-500">{{ __('laytime.excepted_total', ['duration' => $duration($result->exceptedMinutes)]) }}</dd></div>
                <div>
                    @if ($result->isOnDemurrage())
                        <dt class="text-xs text-slate-500">{{ __('laytime.expired_at') }}</dt><dd class="text-lg font-semibold text-red-700" data-expired>{{ $local($result->laytimeExpiredAt) }}</dd>
                    @else
                        <dt class="text-xs text-slate-500">{{ __('laytime.remaining') }}</dt><dd class="text-lg font-semibold" data-remaining>{{ $duration($result->remainingMinutes) }}</dd>
                    @endif
                </div>
                <div><dt class="text-xs text-slate-500">{{ __('laytime.demurrage') }}</dt><dd @class(['text-lg font-semibold', 'text-red-700' => $result->demurrageMinutes > 0]) data-demurrage>{{ $result->demurrage?->format() ?? '—' }}</dd><dd class="text-xs text-slate-500">{{ $duration($result->demurrageMinutes) }}</dd></div>
                <div><dt class="text-xs text-slate-500">{{ __('laytime.despatch') }}</dt><dd class="text-lg font-semibold text-emerald-700" data-despatch>{{ $result->despatchMinutes > 0 ? ($result->despatch?->format() ?? '—') : '—' }}</dd>@if ($result->despatchMinutes > 0)<dd class="text-xs text-slate-500">{{ $duration($result->despatchMinutes) }}</dd>@endif</div>
            </dl>
            @if ($result->notes !== [])
                <ul class="mt-3 space-y-1 text-xs text-slate-600" data-laytime-notes>@foreach ($result->notes as $note)<li>ℹ {{ __('laytime.notes.'.$note) }}</li>@endforeach</ul>
            @endif
        </section>

        <div class="grid gap-4 lg:grid-cols-2">
            <x-card :title="__('laytime.facts_title')" :description="__('laytime.facts_help', ['zone' => $port->timezone])">
                <dl class="divide-y divide-slate-100 text-sm">
                    @foreach ([
                        ['nor_tendered_at', Field::NorTenderedAt, $loaded->inputs->norTenderedAt, $loaded->factEvents['nor_tendered_at']],
                        ['commenced_at', Field::CommencedAt, $loaded->inputs->commencedAt, $loaded->factEvents['commenced_at']],
                        ['completed_at', Field::CompletedAt, $loaded->inputs->completedAt, $loaded->factEvents['completed_at']],
                    ] as [$key, $fieldEnum, $value, $event])
                        <div class="flex flex-wrap items-center justify-between gap-2 py-2" data-fact="{{ $key }}">
                            <dt class="text-slate-600">{{ $fieldEnum->label() }}</dt>
                            <dd class="font-medium">{{ $local($value) }}
                                @if ($event && $value && ! $event->occurred_at->equalTo($value))<span class="ml-1 rounded bg-amber-100 px-1 text-xs text-amber-900">{{ __('laytime.overridden_from', ['value' => $local($event->occurred_at)]) }}</span>@endif
                            </dd>
                        </div>
                    @endforeach
                    <div class="flex justify-between py-2"><dt class="text-slate-600">{{ __('laytime.override_fields.notice_hours') }}</dt><dd class="font-medium">{{ $loaded->inputs->noticeHours }} h</dd></div>
                    <div class="flex justify-between py-2"><dt class="text-slate-600">{{ __('laytime.commencement') }}</dt><dd class="font-medium" data-commencement>{{ $local($result->laytimeCommencedAt) }}</dd></div>
                    <div class="flex justify-between py-2"><dt class="text-slate-600">{{ __('laytime.rates') }}</dt><dd class="font-medium">{{ $loaded->inputs->demurrageRatePerDay?->format() ?? '—' }} / {{ $loaded->inputs->despatchRatePerDay?->format() ?? '—' }}</dd></div>
                </dl>
            </x-card>

            <x-card :title="__('laytime.periods_title')" :description="__('laytime.periods_help')">
                @if ($loaded->sofPeriods === [])
                    <p class="text-sm text-slate-500">{{ __('laytime.no_periods') }}</p>
                @else
                    <ul class="divide-y divide-slate-100 text-sm">
                        @foreach ($loaded->sofPeriods as $period)
                            <li class="py-2" x-data="{ open: false }" data-period="{{ $period['event']->type->code }}" data-period-effect="{{ $period['effect']->value }}">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <span class="font-medium">{{ $period['event']->type->label() }}</span>
                                    <span @class(['rounded-full px-2 py-0.5 text-xs', 'bg-emerald-50 text-emerald-800' => $period['effect']->value === 'excluded', 'bg-slate-100 text-slate-700' => $period['effect']->value === 'counts'])>{{ $period['effect']->label() }}@if ($period['effect'] !== $period['default']) · {{ __('laytime.overridden') }}@endif</span>
                                </div>
                                <p class="text-xs text-slate-500">{{ $local($period['event']->occurred_at) }} – {{ $local($period['to']) }}@if ($period['event']->ended_at === null) · {{ __('laytime.open_period') }}@endif</p>
                                @if ($canOverride)
                                    <button type="button" class="min-h-11 text-xs text-brand-600" @click="open = !open">{{ __('laytime.change_effect') }}</button>
                                    <form x-cloak x-show="open" method="POST" action="{{ route('operations.laytime.overrides.store', $operation) }}" class="mt-1 flex flex-col gap-2 sm:flex-row sm:items-end">
                                        @csrf
                                        <input type="hidden" name="field" value="period_effect">
                                        <input type="hidden" name="sof_event" value="{{ $period['event']->ulid }}">
                                        <input type="hidden" name="effect" value="{{ $period['effect']->value === 'counts' ? 'excluded' : 'counts' }}">
                                        <div class="flex-1"><x-input :id="'pe-'.$period['event']->ulid" name="reason" :label="__('laytime.fields.reason_to', ['effect' => ($period['effect']->value === 'counts' ? App\Domain\Laytime\Enums\LaytimeEffect::Excluded : App\Domain\Laytime\Enums\LaytimeEffect::Counts)->label()])" required minlength="5" /></div>
                                        <x-button variant="secondary">{{ __('ui.save') }}</x-button>
                                    </form>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        </div>

        <x-card :title="__('laytime.timeline_title')">
            <div class="overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th class="px-2 py-2.5">{{ __('laytime.from') }}</th><th class="px-2 py-2.5">{{ __('laytime.to') }}</th><th class="px-2 py-2.5 text-right">{{ __('laytime.duration_label') }}</th><th class="px-2 py-2.5">{{ __('laytime.kind') }}</th><th class="px-2 py-2.5">{{ __('laytime.why') }}</th></tr></thead>
                    <tbody>
                        @foreach ($result->segments as $segment)
                            <tr class="border-t border-slate-100" data-segment="{{ $segment->kind->value }}">
                                <td class="whitespace-nowrap px-2 py-1">{{ $local($segment->from) }}</td>
                                <td class="whitespace-nowrap px-2 py-1">{{ $local($segment->to) }}</td>
                                <td class="whitespace-nowrap px-2 py-1 text-right">{{ $duration($segment->minutes()) }}</td>
                                <td class="px-2 py-2.5"><span class="rounded-full px-2 py-0.5 text-xs {{ $kindClass[$segment->kind->value] }}">{{ $segment->kind->label() }}</span></td>
                                <td class="px-2 py-2.5 text-xs text-slate-600">{{ implode(', ', array_map($reasonLabel, $segment->reasons)) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    @endif

    @if ($canOverride && ($result || in_array('nor_or_commencement', $missing, true) || in_array('allowance', $missing, true) || in_array('cargo_quantity', $missing, true)))
        <x-card :title="__('laytime.override_title')" :description="__('laytime.override_help', ['zone' => $port->timezone])">
            <form method="POST" action="{{ route('operations.laytime.overrides.store', $operation) }}" class="space-y-3" x-data="{ field: 'commenced_at' }">
                @csrf
                <div class="grid gap-3 sm:grid-cols-3">
                    <div>
                        <label for="override-field" class="block text-sm font-medium text-slate-700">{{ __('laytime.fields.field') }}</label>
                        <select id="override-field" name="field" x-model="field" class="{{ $field }}">
                            @foreach (Field::cases() as $case)
                                @if ($case !== Field::PeriodEffect)<option value="{{ $case->value }}">{{ $case->label() }}</option>@endif
                            @endforeach
                        </select>
                    </div>
                    <div x-show="['nor_tendered_at', 'commenced_at', 'completed_at'].includes(field)"><x-input id="override-at" name="at" type="datetime-local" :label="__('laytime.fields.at')" /></div>
                    <div x-cloak x-show="['notice_hours', 'allowed_hours'].includes(field)"><x-input id="override-hours" name="hours" inputmode="decimal" :label="__('laytime.fields.hours')" /></div>
                    <div x-cloak x-show="field === 'extra_period'"><x-input id="override-label" name="label" :label="__('laytime.fields.label')" /></div>
                    <div x-cloak x-show="field === 'extra_period'"><x-input id="override-from" name="from" type="datetime-local" :label="__('laytime.from')" /></div>
                    <div x-cloak x-show="field === 'extra_period'"><x-input id="override-to" name="to" type="datetime-local" :label="__('laytime.to')" /></div>
                    <div x-cloak x-show="field === 'extra_period'"><x-select id="override-effect" name="effect" :label="__('laytime.fields.effect')" :options="collect(App\Domain\Laytime\Enums\LaytimeEffect::cases())->mapWithKeys(fn ($e) => [$e->value => $e->label()])->all()" selected="excluded" /></div>
                </div>
                <x-input id="override-reason" name="reason" :label="__('laytime.fields.reason')" required minlength="5" />
                <x-button variant="secondary">{{ __('laytime.add_override') }}</x-button>
            </form>
        </x-card>
    @endif

    <x-card :title="__('laytime.override_log_title')">
        @if ($overrideLog->isEmpty())
            <p class="text-sm text-slate-500">{{ __('laytime.no_overrides') }}</p>
        @else
            <ul class="divide-y divide-slate-100 text-sm" data-override-log>
                @foreach ($overrideLog as $entry)
                    <li class="py-2" x-data="{ open: false }" data-override="{{ $entry->field->value }}" data-override-active="{{ $entry->revoked_at ? '0' : '1' }}">
                        <p @class(['font-medium', 'text-slate-400 line-through' => $entry->revoked_at])>{{ $entry->field->label() }}@if ($entry->sofEvent) · {{ $entry->sofEvent->type->label() }}@endif:
                            {{ __('laytime.old_new', ['old' => json_encode($entry->old_value, JSON_UNESCAPED_UNICODE) ?: '—', 'new' => json_encode($entry->new_value, JSON_UNESCAPED_UNICODE)]) }}</p>
                        <p class="text-xs text-slate-500">{{ $entry->createdBy?->name }} · {{ $time->format($entry->created_at ?? now()) }} · {{ $entry->reason }}</p>
                        @if ($entry->revoked_at)
                            <p class="text-xs text-slate-500">{{ __('laytime.revoked_line', ['name' => $entry->revokedBy?->name, 'time' => $time->format($entry->revoked_at), 'reason' => $entry->revoke_reason]) }}</p>
                        @elseif ($canOverride)
                            <button type="button" class="min-h-11 text-xs text-brand-600" @click="open = !open">{{ __('laytime.revoke') }}</button>
                            <form x-cloak x-show="open" method="POST" action="{{ route('laytime-overrides.revoke', $entry) }}" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                                @csrf
                                <div class="flex-1"><x-input :id="'rv-'.$entry->ulid" name="reason" :label="__('laytime.fields.reason')" required minlength="5" /></div>
                                <x-button variant="secondary">{{ __('laytime.revoke') }}</x-button>
                            </form>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>

    <x-card :title="__('laytime.history_title')">
        @if ($history->isEmpty())
            <p class="text-sm text-slate-500">{{ __('laytime.no_history') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th class="px-2 py-2.5">{{ __('reconciliation.run_at') }}</th><th class="px-2 py-2.5">{{ __('reconciliation.stage') }}</th><th class="px-2 py-2.5 text-right">{{ __('laytime.used') }}</th><th class="px-2 py-2.5 text-right">{{ __('laytime.demurrage') }}</th><th class="px-2 py-2.5 text-right">{{ __('laytime.despatch') }}</th><th class="px-2 py-2.5">{{ __('reconciliation.fingerprint') }}</th></tr></thead>
                    <tbody>
                        @foreach ($history as $calc)
                            <tr class="border-t border-slate-100" data-history-row>
                                <td class="whitespace-nowrap px-2 py-1">{{ $time->format($calc->created_at ?? now()) }}<br><span class="text-xs text-slate-500">{{ $calc->calculatedBy?->name }}</span></td>
                                <td class="px-2 py-2.5">{{ $calc->stage->label() }}@if (count($calc->inputs['overrides'] ?? []) > 0)<br><span class="text-xs text-amber-800">{{ __('laytime.overrides_active', ['count' => count($calc->inputs['overrides'])]) }}</span>@endif</td>
                                <td class="whitespace-nowrap px-2 py-1 text-right">{{ $duration($calc->used_minutes) }}</td>
                                <td class="whitespace-nowrap px-2 py-1 text-right">{{ $calc->demurrage()?->format() ?? '—' }}</td>
                                <td class="whitespace-nowrap px-2 py-1 text-right">{{ $calc->despatch_minutes > 0 ? ($calc->despatch()?->format() ?? '—') : '—' }}</td>
                                <td class="px-2 py-2.5 font-mono text-xs text-slate-500" title="{{ $calc->fingerprint }}">{{ substr($calc->fingerprint, 0, 12) }}… · {{ $calc->engine_version }}
                                    @if ($calc->demurrage_minutes > 0 || $calc->despatch_minutes > 0)
                                        @can('create', [App\Models\CaseFile::class, $operation])
                                            <br><a class="font-sans text-brand-700 underline" href="{{ route('cases.create', ['laytime' => $calc->ulid]) }}" data-open-claim>{{ __('laytime.open_claim') }}</a>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>
</x-layouts.app>
