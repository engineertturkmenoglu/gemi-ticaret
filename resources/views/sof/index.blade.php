@php
    $duration = function (int $minutes): string {
        return __('sof.duration', ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60]);
    };
@endphp
<x-layouts.app :title="__('sof.title').' · '.$operation->reference">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <a href="{{ route('operations.show', $operation) }}" class="text-sm text-brand-600 hover:underline">← {{ $operation->reference }} · {{ $operation->vessel?->name ?? __('operations.no_vessel') }}</a>
            <p class="mt-1 text-sm text-slate-600">{{ __('sof.subtitle', ['port' => $port->name, 'zone' => $port->timezone]) }}</p>
        </div>
        <nav class="flex rounded-lg border border-slate-200 bg-white p-1 text-sm" aria-label="{{ __('sof.fields.port_side') }}">
            @foreach ([App\Domain\Sof\Enums\PortSide::Load, App\Domain\Sof\Enums\PortSide::Discharge] as $option)
                <a href="{{ route('operations.sof.index', [$operation, 'side' => $option->value]) }}" @class([
                    'flex min-h-11 flex-1 items-center justify-center rounded-md px-3 text-center',
                    'bg-brand-600 font-semibold text-white' => $option === $side,
                    'text-slate-600 hover:bg-slate-100' => $option !== $side,
                ]) @if ($option === $side) aria-current="page" @endif>{{ $option->label() }} ({{ $counts[$option->value] }})</a>
            @endforeach
        </nav>
    </div>

    @if ($warnings !== [])
        <div role="alert" class="rounded-xl border border-amber-200 bg-amber-50 p-4">
            <p class="text-sm font-semibold text-amber-900">{{ __('sof.warnings_title') }}</p>
            <ul class="mt-1 space-y-1 text-sm text-amber-900">
                @foreach ($warnings as $warning)
                    <li>⚠ {{ $warning->message() }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @error('reason') <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div> @enderror
    @error('occurred_at') <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div> @enderror
    @error('ended_at') <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div> @enderror
    @error('source_document') <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div> @enderror

    @error('ai') <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" data-ai-error>{{ $message }}</div> @enderror

    @can('proposeSof', $operation)
        <x-card :title="__('ai.proposal.sof_extract_title')" :description="__('ai.proposal.sof_extract_help')">
            @if ($openProposal)
                <p class="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" data-open-proposal>
                    {{ __('ai.proposal.sof_open', ['document' => $openProposal->source_name ?? '—', 'count' => $openProposal->pendingCount()]) }}
                    <a href="{{ route('sof-proposals.show', $openProposal) }}" class="font-semibold underline">{{ __('ai.proposal.review') }}</a>
                </p>
            @elseif (! $aiEnabled)
                <p class="text-sm text-slate-600" data-ai-off>{{ __('ai.explain.disabled') }}</p>
            @elseif ($readableDocuments === [])
                <p class="text-sm text-slate-600" data-no-documents>{{ __('ai.proposal.no_documents') }}</p>
            @else
                <form method="POST" action="{{ route('operations.sof-proposals.store', $operation) }}" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                    @csrf
                    <div class="flex-1"><x-select name="document" :label="__('documents.fields.title')" :options="$readableDocuments" /></div>
                    <x-button variant="secondary" data-extract>{{ __('ai.proposal.sof_extract') }}</x-button>
                </form>
            @endif
        </x-card>
    @endcan

    @can('create', [App\Models\SofEvent::class, $operation])
        <x-card :title="__('sof.record')" :description="__('sof.record_help', ['port' => $port->name])">
            <form method="POST" action="{{ route('operations.sof.store', $operation) }}" class="space-y-3">
                @csrf
                @include('sof.partials.event-fields', ['event' => null])
                <x-button>{{ __('sof.record') }}</x-button>
            </form>
        </x-card>
    @endcan

    @if ($days->isEmpty())
        <x-card><p class="text-sm text-slate-500">{{ __('sof.empty') }}</p></x-card>
    @else
        <div class="space-y-6">
            @foreach ($days as $day => $events)
                <section>
                    <h2 class="sticky top-14 z-10 -mx-4 bg-slate-50/95 px-4 py-2 text-sm font-semibold text-slate-700 backdrop-blur sm:mx-0 sm:px-0">
                        {{ Carbon\CarbonImmutable::parse($day, $zone)->locale(app()->getLocale())->isoFormat('dddd, D MMMM YYYY') }}
                    </h2>
                    <ol class="relative mt-2 space-y-3 border-l-2 border-slate-200 pl-5">
                        @foreach ($events as $event)
                            @php($isWarned = collect($warnings)->contains(fn ($w) => in_array($event->ulid, $w->eventUlids, true)))
                            <li class="relative" x-data="{ editing: false, removing: false }">
                                <span @class([
                                    'absolute -left-[1.72rem] top-3 h-3 w-3 rounded-full ring-4 ring-slate-50',
                                    'bg-red-500' => $event->type->category->value === 'stoppage',
                                    'bg-brand-600' => $event->type->milestone !== null,
                                    'bg-slate-400' => $event->type->category->value !== 'stoppage' && $event->type->milestone === null,
                                ]) aria-hidden="true"></span>
                                <div @class(['rounded-xl border bg-white p-3 shadow-sm', 'border-amber-300' => $isWarned, 'border-slate-200' => ! $isWarned])>
                                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                                        <p class="font-mono text-sm font-semibold text-slate-900">
                                            {{ $event->occurred_at->setTimezone($zone)->format('H:i') }}
                                            @if ($event->type->is_period)
                                                – {{ $event->ended_at ? $event->ended_at->setTimezone($zone)->format($event->ended_at->setTimezone($zone)->isSameDay($event->occurred_at->setTimezone($zone)) ? 'H:i' : 'd.m H:i') : __('sof.ongoing') }}
                                            @endif
                                        </p>
                                        <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ $event->confidence->label() }}</span>
                                    </div>
                                    <p class="mt-1 font-medium text-slate-900">
                                        {{ $event->type->label() }}
                                        @if ($event->durationMinutes() !== null)<span class="text-sm font-normal text-slate-500">· {{ $duration($event->durationMinutes()) }}</span>@endif
                                    </p>
                                    @if ($event->remarks)<p class="mt-1 whitespace-pre-line text-sm text-slate-600">{{ $event->remarks }}</p>@endif
                                    <p class="mt-1 text-xs text-slate-500">
                                        {{ __('sof.recorded_by', ['name' => $event->recordedBy?->name ?? __('audit.system_actor')]) }}
                                        @if ($event->sourceDocument) · {{ __('sof.source') }}: <a class="text-brand-600 hover:underline" href="{{ route('documents.download', $event->sourceDocument) }}">{{ $event->sourceDocument->title }}</a>@endif
                                    </p>

                                    @if ($event->revisions->isNotEmpty())
                                        <details class="mt-2 text-xs">
                                            <summary class="cursor-pointer text-brand-600">{{ trans_choice('sof.corrections', $event->revisions->count(), ['count' => $event->revisions->count()]) }}</summary>
                                            <ul class="mt-2 space-y-2">
                                                @foreach ($event->revisions as $revision)
                                                    <li class="rounded bg-slate-50 p-2">
                                                        <p class="text-slate-600"><x-datetime :value="$revision->changed_at" /> · {{ $revision->changedBy?->name }} — {{ $revision->reason }}</p>
                                                        @foreach ($revision->old_values as $field => $old)
                                                            <p class="font-mono text-slate-500">{{ $field }}: <span class="text-red-700 line-through">{{ is_scalar($old) ? $old : json_encode($old) }}</span> → <span class="text-emerald-700">{{ is_scalar($revision->new_values[$field] ?? null) ? $revision->new_values[$field] : json_encode($revision->new_values[$field] ?? null) }}</span></p>
                                                        @endforeach
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </details>
                                    @endif

                                    @can('update', $event)
                                        <div class="mt-3 flex flex-wrap gap-2">
                                            <x-button type="button" variant="secondary" @click="editing = !editing; removing = false">{{ __('sof.correct') }}</x-button>
                                            <x-button type="button" variant="secondary" @click="removing = !removing; editing = false">{{ __('sof.remove') }}</x-button>
                                        </div>
                                        <form x-cloak x-show="editing" method="POST" action="{{ route('sof-events.update', $event) }}" class="mt-3 space-y-3 border-t border-slate-100 pt-3">
                                            @csrf
                                            @method('PUT')
                                            @include('sof.partials.event-fields', ['event' => $event])
                                            <x-button>{{ __('ui.save') }}</x-button>
                                        </form>
                                        <form x-cloak x-show="removing" method="POST" action="{{ route('sof-events.destroy', $event) }}" class="mt-3 space-y-3 border-t border-slate-100 pt-3">
                                            @csrf
                                            @method('DELETE')
                                            <x-input :id="'remove-'.$event->ulid" name="reason" :label="__('sof.fields.reason')" minlength="5" required />
                                            <x-button variant="danger">{{ __('sof.remove') }}</x-button>
                                        </form>
                                    @endcan
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>
            @endforeach
        </div>
    @endif

    @if ($removed->isNotEmpty())
        <details class="rounded-xl border border-slate-200 bg-white p-4">
            <summary class="cursor-pointer text-sm font-medium text-slate-700">{{ __('sof.removed_events') }} ({{ $removed->count() }})</summary>
            <ul class="mt-3 space-y-2 text-sm text-slate-500">
                @foreach ($removed as $event)
                    <li><span class="line-through">{{ $event->occurred_at->setTimezone($zone)->format('d.m.Y H:i') }} {{ $event->type->label() }}</span> — {{ __('sof.removed_reason', ['reason' => $event->deletion_reason]) }}</li>
                @endforeach
            </ul>
        </details>
    @endif
</x-layouts.app>
