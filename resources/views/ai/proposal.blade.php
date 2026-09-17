<x-layouts.app :title="__('ai.proposal.title').' · '.$contract->reference">
    <div class="min-w-0">
        <a href="{{ route('contracts.show', $contract) }}" class="text-sm text-brand-600 hover:underline">← {{ $contract->reference }}</a>
        <h2 class="mt-1 text-lg font-semibold text-slate-900">{{ __('ai.proposal.title') }}</h2>
        <p class="mt-1 text-sm text-slate-600">{{ __('ai.proposal.subtitle', [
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

    <x-card :title="__('ai.proposal.fields_title')" :description="__('ai.proposal.fields_help')">
        <ul class="space-y-4">
            @foreach ($proposal->fields as $field)
                <li class="rounded-xl border border-slate-200 p-3" data-proposal-field="{{ $field->path }}">
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <span class="font-medium text-slate-900">{{ __('ai.terms.'.$field->path) }}</span>
                        <span @class([
                            'rounded-full px-2 py-0.5 text-xs font-medium',
                            'bg-emerald-100 text-emerald-800' => $field->status === App\Domain\Intelligence\Enums\ProposalFieldStatus::Accepted,
                            'bg-red-100 text-red-800' => $field->status === App\Domain\Intelligence\Enums\ProposalFieldStatus::Rejected,
                            'bg-slate-100 text-slate-700' => $field->status === App\Domain\Intelligence\Enums\ProposalFieldStatus::Pending,
                        ]) data-field-status="{{ $field->status->value }}">{{ $field->status->label() }}</span>
                    </div>

                    <dl class="mt-2 grid gap-2 text-sm sm:grid-cols-2">
                        <div><dt class="text-xs text-slate-500">{{ __('ai.proposal.current') }}</dt><dd class="mt-0.5 tabular-nums">{{ $field->current_value ?? __('ai.proposal.empty') }}</dd></div>
                        <div><dt class="text-xs text-slate-500">{{ __('ai.proposal.proposed') }}</dt><dd class="mt-0.5 font-medium tabular-nums" data-proposed>{{ $field->proposed_value }}</dd></div>
                    </dl>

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
                        @can('confirm', $proposal)
                            <form method="POST" action="{{ route('ai-proposal-fields.decide', $field) }}" class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-end">
                                @csrf
                                <div class="sm:w-56">
                                    <x-input :id="'value-'.$field->ulid" name="value" :label="__('ai.proposal.confirm_value')" :value="$field->proposed_value" />
                                </div>
                                <input type="hidden" name="decision" value="accept">
                                <x-button data-accept>{{ __('ai.proposal.accept') }}</x-button>
                            </form>
                            <form method="POST" action="{{ route('ai-proposal-fields.decide', $field) }}" class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-end">
                                @csrf
                                <input type="hidden" name="decision" value="reject">
                                <div class="flex-1"><x-input :id="'reason-'.$field->ulid" name="reason" :label="__('ai.proposal.reject_reason')" optional /></div>
                                <x-button variant="secondary" data-reject>{{ __('ai.proposal.reject') }}</x-button>
                            </form>
                        @endcan
                    @endif
                </li>
            @endforeach
        </ul>
    </x-card>

    @if ($proposal->status->isOpen())
        @can('confirm', $proposal)
            <x-card :title="__('ai.proposal.finish_title')" :description="__('ai.proposal.finish_help')">
                <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
                    @if ($proposal->pendingCount() === 0 && $proposal->acceptedCount() > 0)
                        <form method="POST" action="{{ route('ai-proposals.apply', $proposal) }}">
                            @csrf
                            <x-button data-apply>{{ __('ai.proposal.apply', ['count' => $proposal->acceptedCount()]) }}</x-button>
                        </form>
                    @else
                        <p class="text-sm text-slate-600" data-apply-blocked>{{ $proposal->pendingCount() > 0 ? __('ai.errors.fields_pending') : __('ai.errors.nothing_accepted') }}</p>
                    @endif
                    <form method="POST" action="{{ route('ai-proposals.discard', $proposal) }}" class="flex flex-1 flex-col gap-2 sm:flex-row sm:items-end">
                        @csrf
                        <div class="flex-1"><x-input name="reason" :label="__('ai.proposal.discard_reason')" optional /></div>
                        <x-button variant="secondary" data-discard>{{ __('ai.proposal.discard') }}</x-button>
                    </form>
                </div>
            </x-card>
        @endcan
    @endif
</x-layouts.app>
