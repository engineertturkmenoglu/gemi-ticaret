<x-layouts.app :title="__('ai.proposal.sof_title').' · '.$operation->reference">
    <div class="min-w-0">
        <a href="{{ route('operations.sof.index', $operation) }}" class="text-sm text-brand-600 hover:underline">← {{ $operation->reference }} · {{ __('sof.title') }}</a>
        <h2 class="mt-1 text-lg font-semibold text-slate-900">{{ __('ai.proposal.sof_title') }}</h2>
        <p class="mt-1 text-sm text-slate-600">{{ __('ai.proposal.sof_subtitle', [
            'document' => $proposal->source_name ?? '—',
            'model' => $proposal->interaction?->model ?? '—',
            'version' => $proposal->prompt_version,
        ]) }}</p>
    </div>

    @error('ai')<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" data-ai-error>{{ $message }}</div>@enderror

    <div class="flex flex-wrap items-center gap-3 rounded-lg border border-slate-200 bg-white px-4 py-3 text-sm">
        <span @class(['rounded-full px-2 py-0.5 font-medium', 'bg-amber-100 text-amber-900' => $proposal->status->isOpen(), 'bg-slate-100 text-slate-700' => ! $proposal->status->isOpen()]) data-proposal-status="{{ $proposal->status->value }}">{{ $proposal->status->label() }}</span>
        <span class="text-slate-600">{{ __('ai.proposal.counts', ['accepted' => $proposal->acceptedCount(), 'pending' => $proposal->pendingCount(), 'total' => $proposal->fields->count()]) }}</span>
    </div>

    <x-card :title="__('ai.proposal.sof_fields_title')" :description="__('ai.proposal.sof_fields_help')">
        <ul class="space-y-3">
            @foreach ($proposal->fields as $field)
                @php
                    $event = $events[$field->id] ?? null;
                @endphp
                <li class="rounded-xl border border-slate-200 p-3" data-proposal-field="{{ $field->path }}">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <span class="font-medium text-slate-900" data-event-type>{{ $event ? ($types[$event->type->code] ?? $event->type->code) : __('ai.proposal.unreadable') }}</span>
                        <span @class([
                            'rounded-full px-2 py-0.5 text-xs font-medium',
                            'bg-emerald-100 text-emerald-800' => $field->status === App\Domain\Intelligence\Enums\ProposalFieldStatus::Accepted,
                            'bg-red-100 text-red-800' => $field->status === App\Domain\Intelligence\Enums\ProposalFieldStatus::Rejected,
                            'bg-slate-100 text-slate-700' => $field->status === App\Domain\Intelligence\Enums\ProposalFieldStatus::Pending,
                        ]) data-field-status="{{ $field->status->value }}">{{ $field->status->label() }}</span>
                    </div>

                    @if ($event)
                        <p class="mt-1 text-sm text-slate-700">
                            <span data-event-side>{{ $event->portSide === App\Domain\Sof\Enums\PortSide::Load ? __('sof.port_sides.load') : __('sof.port_sides.discharge') }}</span>
                            · <span class="tabular-nums" data-event-start>{{ $event->startsAtLocal->format('Y-m-d H:i') }}</span>
                            @if ($event->endsAtLocal)– <span class="tabular-nums" data-event-end>{{ $event->endsAtLocal->format('Y-m-d H:i') }}</span>@endif
                            <span class="text-xs text-slate-500">{{ __('ai.proposal.port_local') }}</span>
                        </p>
                    @endif

                    @if ($field->quote)
                        <blockquote class="mt-2 border-l-2 border-slate-300 pl-3 text-sm italic text-slate-600" data-quote>“{{ $field->quote }}”</blockquote>
                    @endif

                    @if ($field->status !== App\Domain\Intelligence\Enums\ProposalFieldStatus::Pending)
                        <p class="mt-2 text-xs text-slate-500">
                            {{ __('ai.proposal.decided_by', ['who' => $field->decidedBy?->name ?? '—']) }}
                            @if ($field->accepted_value !== null && $field->accepted_value !== $field->proposed_value)
                                · <span class="font-medium text-slate-700" data-edited>{{ __('ai.proposal.edited_to', ['value' => $field->accepted_value]) }}</span>
                            @endif
                            @if ($field->rejection_reason) · {{ $field->rejection_reason }} @endif
                        </p>
                    @elseif ($proposal->status->isOpen())
                        @can('confirmSof', $proposal)
                            <div class="mt-3 grid gap-2 sm:grid-cols-[1fr_auto]">
                                <form method="POST" action="{{ route('ai-proposal-fields.decide', $field) }}" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                                    @csrf
                                    <input type="hidden" name="decision" value="accept">
                                    <div class="flex-1"><x-input :id="'value-'.$field->ulid" name="value" :label="__('ai.proposal.confirm_event')" :value="$field->proposed_value" :hint="__('ai.proposal.event_format')" /></div>
                                    <x-button data-accept>{{ __('ai.proposal.accept') }}</x-button>
                                </form>
                                <form method="POST" action="{{ route('ai-proposal-fields.decide', $field) }}" class="flex items-end">
                                    @csrf
                                    <input type="hidden" name="decision" value="reject">
                                    <x-button variant="secondary" data-reject>{{ __('ai.proposal.reject') }}</x-button>
                                </form>
                            </div>
                        @endcan
                    @endif
                </li>
            @endforeach
        </ul>
    </x-card>

    @if ($proposal->status->isOpen())
        @can('confirmSof', $proposal)
            <x-card :title="__('ai.proposal.finish_title')" :description="__('ai.proposal.sof_finish_help')">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    @if ($proposal->pendingCount() === 0 && $proposal->acceptedCount() > 0)
                        <form method="POST" action="{{ route('sof-proposals.apply', $proposal) }}">
                            @csrf
                            <x-button data-apply>{{ __('ai.proposal.apply', ['count' => $proposal->acceptedCount()]) }}</x-button>
                        </form>
                    @else
                        <p class="text-sm text-slate-600" data-apply-blocked>{{ $proposal->pendingCount() > 0 ? __('ai.errors.fields_pending') : __('ai.errors.nothing_accepted') }}</p>
                    @endif
                    <form method="POST" action="{{ route('sof-proposals.discard', $proposal) }}" class="flex flex-1 flex-col gap-2 sm:flex-row sm:items-end">
                        @csrf
                        <div class="flex-1"><x-input name="reason" :label="__('ai.proposal.discard_reason')" optional /></div>
                        <x-button variant="secondary" data-discard>{{ __('ai.proposal.discard') }}</x-button>
                    </form>
                </div>
            </x-card>
        @endcan
    @endif
</x-layouts.app>
