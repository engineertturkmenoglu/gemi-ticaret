@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
<x-layouts.app :title="$operation->reference">
    <div class="flex flex-col gap-4">
        <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
                @include('operations.partials.status-badge', ['status' => $operation->status])
                @if ($operation->title)<span class="text-sm text-slate-600">{{ $operation->title }}</span>@endif
            </div>
            <p class="mt-2 font-serif text-xl font-semibold text-slate-900">{{ $operation->vessel?->name ?? __('operations.no_vessel') }}@if ($chain->hasSeveralVessels()) <span class="font-sans text-sm font-medium text-brass-700">{{ __('operations.vessels.and_more', ['count' => count($chain->links) - 1]) }}</span>@endif <span class="text-slate-400">·</span> {{ $operation->commodity->name }}</p>
            <p class="text-sm text-slate-600">{{ $operation->loadPort->label() }} → {{ $operation->dischargePort->label() }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            @can('viewAny', [App\Models\Anomaly::class, $operation])
                @php($openExceptions = App\Models\Anomaly::query()->where('operation_id', $operation->id)->active()->count())
                <x-button variant="secondary" :href="route('operations.anomalies.index', $operation)">{{ __('anomalies.open') }}@if ($openExceptions > 0) <span class="rounded-full bg-amber-100 px-2 text-xs text-amber-900" data-open-exceptions>{{ $openExceptions }}</span>@endif</x-button>
            @endcan
            @can('viewAny', App\Models\Invoice::class)
                <x-button variant="secondary" :href="route('invoices.index', ['operation' => $operation->ulid])">{{ __('invoices.open') }}</x-button>
            @endcan
            @can('explain', $operation)
                <x-button variant="secondary" :href="route('operations.explanation', $operation)">{{ __('ai.explain.open') }}</x-button>
            @endcan
            @can('view', [App\Models\Cost::class, $operation])
                <x-button variant="secondary" :href="route('operations.costs.index', $operation)">{{ __('finance.costs_open') }}</x-button>
                <x-button variant="secondary" :href="route('operations.pnl', $operation)">{{ __('finance.pnl.open') }}</x-button>
            @endcan
            @can('view', [App\Models\LaytimeCalculation::class, $operation])
                <x-button variant="secondary" :href="route('operations.laytime.show', $operation)">{{ __('laytime.open') }}</x-button>
            @endcan
            @can('view', [App\Models\ReconciliationRun::class, $operation])
                <x-button variant="secondary" :href="route('operations.reconciliation.show', $operation)">{{ __('reconciliation.open') }}</x-button>
            @endcan
            @can('viewVesselFigures', [App\Models\MeasurementEvent::class, $operation])
                <x-button variant="secondary" :href="route('operations.quantities.index', $operation)">{{ __('quantities.open') }}</x-button>
            @endcan
            @can('viewAny', [App\Models\TransportLeg::class, $operation])
                <x-button variant="secondary" :href="route('operations.trips.index', $operation)">{{ __('trips.open_trips') }}</x-button>
            @endcan
            @can('viewAny', [App\Models\SofEvent::class, $operation])
                <x-button variant="secondary" :href="route('operations.sof.index', $operation)">{{ __('sof.open') }}</x-button>
            @endcan
            @can('update', $operation)
                <x-button variant="secondary" :href="route('operations.edit', $operation)">{{ __('operations.edit') }}</x-button>
            @endcan
        </div>
    </div>

    @if ($attentionReasons !== [])
        <div role="alert" class="rounded-xl border border-amber-200 bg-amber-50 p-4">
            <ul class="space-y-1 text-sm text-amber-900">
                @foreach ($attentionReasons as $reason)
                    <li>⚠ {{ $reason->label() }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($suggestion && $suggestionEvidence)
        @can('transition', $operation)
            <div class="flex flex-col gap-3 rounded-xl border border-sky-200 bg-sky-50 p-4 sm:flex-row sm:items-center sm:justify-between">
                <p class="text-sm text-sky-900">{{ __('sof.suggestion.body', ['event' => $suggestionEvidence->type->label(), 'time' => $suggestionEvidence->occurred_at->setTimezone($operation->dischargePort->zone())->isoFormat('D MMM HH:mm'), 'port' => $operation->dischargePort->name]) }}</p>
                @if ($suggestion->allowed())
                    <form method="POST" action="{{ route('operations.transition', $operation) }}">
                        @csrf
                        <input type="hidden" name="to" value="{{ $suggestion->to->value }}">
                        <input type="hidden" name="reason" value="{{ __('sof.suggestion.reason', ['event' => $suggestionEvidence->type->label(), 'time' => $suggestionEvidence->occurred_at->setTimezone($operation->dischargePort->zone())->format('d.m.Y H:i'), 'zone' => $operation->dischargePort->timezone]) }}">
                        <x-button class="w-full sm:w-auto">{{ __('operations.move_to', ['status' => $suggestion->to->label()]) }}</x-button>
                    </form>
                @else
                    <p class="text-sm text-sky-900">{{ __($suggestion->blockers[0]) }}</p>
                @endif
            </div>
        @endcan
    @endif

    @include('operations.partials.progress', ['progress' => $progress])

    @error('transition')
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
    @enderror

    @include('operations.partials.vessels', ['chain' => $chain, 'vesselOptions' => $vesselOptions])

    @can('transition', $operation)
        @if ($transitions !== [])
            <x-card :title="__('operations.next_steps')">
                <div class="flex flex-col gap-3">
                    @foreach ($transitions as $check)
                        @if ($check->to->value === 'cancelled')
                            <details class="rounded-lg border border-slate-200 p-3">
                                <summary class="cursor-pointer text-sm font-medium text-red-700">{{ __('operations.cancel_operation') }}</summary>
                                <form method="POST" action="{{ route('operations.transition', $operation) }}" class="mt-3 space-y-3">
                                    @csrf
                                    <input type="hidden" name="to" value="cancelled">
                                    <label for="reason" class="block text-sm font-medium text-slate-700">{{ __('operations.cancel_reason') }}</label>
                                    <textarea id="reason" name="reason" rows="2" required class="block w-full rounded-lg border border-slate-300 px-3 py-2 text-base sm:text-sm"></textarea>
                                    <x-button variant="danger">{{ __('operations.cancel_operation') }}</x-button>
                                </form>
                            </details>
                        @elseif ($check->allowed())
                            <form method="POST" action="{{ route('operations.transition', $operation) }}">
                                @csrf
                                <input type="hidden" name="to" value="{{ $check->to->value }}">
                                <x-button class="w-full sm:w-auto">{{ __('operations.move_to', ['status' => $check->to->label()]) }}</x-button>
                            </form>
                        @else
                            <div class="rounded-lg border border-dashed border-slate-300 p-3">
                                <p class="text-sm font-medium text-slate-500">{{ __('operations.move_to', ['status' => $check->to->label()]) }} — {{ __('operations.blocked') }}</p>
                                <ul class="mt-1 text-sm text-slate-500">
                                    @foreach ($check->blockers as $blocker)
                                        <li>{{ __($blocker) }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    @endforeach
                </div>
            </x-card>
        @endif
    @endcan

    @can('viewAny', [App\Models\SofEvent::class, $operation])
        <div class="grid gap-6 lg:grid-cols-2">
            @include('operations.partials.port-call', ['call' => $dischargeCall, 'port' => $operation->dischargePort])
            @include('operations.partials.port-call', ['call' => $loadCall, 'port' => $operation->loadPort])
        </div>
    @endcan

    <div class="grid gap-6 lg:grid-cols-2">
        <x-card :title="__('operations.sections.cargo')">
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">{{ __('operations.fields.commodity') }}</dt><dd class="font-medium text-slate-800">{{ $operation->commodity->name }} <span class="block text-xs font-normal text-slate-500">{{ $operation->commodity->cargo_type->label() }} · {{ __('cargo.strategies.'.$operation->commodity->reconciliationStrategy()->value) }}</span></dd></div>
                <div><dt class="text-slate-500">{{ __('operations.fields.bl_quantity') }}</dt><dd class="font-medium text-slate-800">
                    @if ($operation->blQuantity())
                        {{ $quantities->format($operation->blQuantity(), $operation->commodity->default_unit, scale: 3) }}
                        @if ($operation->bl_quantity_unit && $operation->bl_quantity_unit !== $operation->commodity->default_unit->value)
                            <span class="block text-xs font-normal text-slate-500">{{ __('operations.captured_as', ['value' => rtrim(rtrim((string) $operation->bl_quantity_original, '0'), '.'), 'unit' => App\Domain\Measurement\Enums\UnitOfMeasure::from($operation->bl_quantity_unit)->symbol()]) }}</span>
                        @endif
                    @else — @endif
                </dd></div>
                <div><dt class="text-slate-500">{{ __('operations.fields.bl_date') }}</dt><dd class="font-medium text-slate-800">{{ $operation->bl_date?->isoFormat('D MMM YYYY') ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">{{ __('operations.fields.vessel') }}</dt><dd class="font-medium text-slate-800">
                    @if ($operation->vessel)<a class="text-brand-600 hover:underline" href="{{ route('vessels.show', $operation->vessel) }}">{{ $operation->vessel->name }}</a>@else — @endif
                    @if ($chain->hasSeveralVessels())<span class="block text-xs font-normal text-slate-500">{{ __('operations.vessels.lead_of', ['count' => count($chain->links)]) }}</span>@endif
                </dd></div>
            </dl>
        </x-card>

        <x-card :title="__('operations.sections.schedule')">
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                <div><dt class="text-slate-500">{{ __('operations.fields.laycan_start') }} – {{ __('operations.fields.laycan_end') }}</dt><dd class="font-medium text-slate-800">{{ $operation->laycan_start?->isoFormat('D MMM') ?? '—' }} – {{ $operation->laycan_end?->isoFormat('D MMM YYYY') ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">{{ __('operations.fields.eta_discharge') }}</dt><dd class="font-medium text-slate-800">
                    @if ($operation->eta_discharge)
                        <x-datetime :value="$operation->eta_discharge" :zone="$operation->dischargePort->zone()" />
                        <span class="block text-xs font-normal text-slate-500">{{ __('operations.eta_port_time', ['port' => $operation->dischargePort->name]) }}</span>
                    @else — @endif
                </dd></div>
            </dl>
        </x-card>

        <x-card :title="__('operations.sections.parties')">
            <dl class="grid gap-4 text-sm sm:grid-cols-2">
                @foreach (['supplier', 'buyer', 'agent'] as $party)
                    <div><dt class="text-slate-500">{{ __('operations.fields.'.$party) }}</dt><dd class="font-medium text-slate-800">
                        @if ($operation->{$party})<a class="text-brand-600 hover:underline" href="{{ route('counterparties.show', $operation->{$party}) }}">{{ $operation->{$party}->name }}</a>@else — @endif
                    </dd></div>
                @endforeach
            </dl>
        </x-card>

        @can(App\Domain\Identity\Enums\Permission::ContractsView->value)
            <x-card :title="__('contracts.contracts_on_operation')">
                @if ($operation->contracts->isEmpty())
                    <p class="text-sm text-slate-500">{{ __('contracts.no_contracts') }}</p>
                @else
                    <ul class="space-y-2 text-sm">
                        @foreach ($operation->contracts as $contract)
                            <li><a class="font-medium text-brand-600 hover:underline" href="{{ route('contracts.show', $contract) }}">{{ $contract->reference }}</a> <span class="text-slate-500">· {{ $contract->contract_type->label() }} · {{ $contract->counterparty->name }}</span></li>
                        @endforeach
                    </ul>
                @endif
            </x-card>
        @endcan

        @can(App\Domain\Identity\Enums\Permission::DocumentsView->value)
            <div class="lg:col-span-2">
                @include('documents.panel', ['parent' => $operation, 'documents' => $operation->documents])
            </div>
        @endcan

        <x-card :title="__('operations.history')">
            <ol class="space-y-3">
                @foreach ($operation->statusChanges as $change)
                    <li class="flex gap-3 text-sm">
                        <span class="mt-1.5 h-2 w-2 shrink-0 rounded-full bg-brand-500" aria-hidden="true"></span>
                        <div class="min-w-0">
                            <p class="font-medium text-slate-900">{{ $change->to_status->label() }}</p>
                            <p class="text-slate-500"><x-datetime :value="$change->changed_at" /> · {{ $change->changedBy?->name ?? __('audit.system_actor') }}</p>
                            @if ($change->reason)<p class="text-slate-600">{{ __('operations.fields.reason') }}: {{ $change->reason }}</p>@endif
                        </div>
                    </li>
                @endforeach
            </ol>
        </x-card>
    </div>
</x-layouts.app>
