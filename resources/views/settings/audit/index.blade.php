<x-layouts.app :title="__('audit.title')">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <p class="max-w-2xl text-sm text-slate-600">{{ __('audit.subtitle') }}</p>
        <div class="flex flex-col gap-2 sm:flex-row sm:items-end">
            <form method="GET" action="{{ route('settings.audit.index') }}" class="flex flex-col gap-2 sm:flex-row sm:items-end">
                <x-select name="event" :label="__('audit.filter_event')" :selected="$selectedEvent" :placeholder="__('audit.all_events')"
                          :options="collect($events)->mapWithKeys(fn ($e) => [$e->value => $e->label()])->all()" />
                <x-button variant="secondary">{{ __('ui.filter') }}</x-button>
            </form>
            <form method="POST" action="{{ route('settings.audit.verify') }}">
                @csrf
                <x-button variant="secondary" class="w-full">{{ __('audit.chain.verify') }}</x-button>
            </form>
        </div>
    </div>

    @if (session('chain_error'))
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ session('chain_error') }}</div>
    @endif

    @if ($entries->isEmpty())
        <x-card><p class="text-sm text-slate-500">{{ __('audit.empty') }}</p></x-card>
    @else
        {{-- Mobile: cards --}}
        <ul class="space-y-3 md:hidden">
            @foreach ($entries as $entry)
                <li class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <div class="flex items-start justify-between gap-3">
                        <p class="font-medium text-slate-900">{{ $entry->event->label() }}@if ($entry->subjectLabel())<span class="font-normal text-slate-500"> · {{ $entry->subjectLabel() }}</span>@endif</p>
                        <span class="shrink-0 text-xs text-slate-400">#{{ $entry->sequence }}</span>
                    </div>
                    <p class="mt-1 text-sm text-slate-600">{{ $entry->actor_name ?? __('audit.system_actor') }}</p>
                    <p class="mt-1 text-xs text-slate-500"><x-datetime :value="$entry->occurred_at" /></p>
                    @include('settings.audit.partials.changes', ['entry' => $entry])
                </li>
            @endforeach
        </ul>

        {{-- md+: table --}}
        <div class="hidden overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm md:block">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-medium uppercase tracking-wide text-slate-500">
                    <tr>
                        <th scope="col" class="px-4 py-3">{{ __('audit.sequence') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('audit.occurred_at') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('audit.filter_event') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('audit.actor') }}</th>
                        <th scope="col" class="px-4 py-3">{{ __('audit.changes') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 align-top">
                    @foreach ($entries as $entry)
                        <tr>
                            <td class="px-4 py-3 text-slate-400">{{ $entry->sequence }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-slate-600"><x-datetime :value="$entry->occurred_at" /></td>
                            <td class="px-4 py-3">
                                <span class="font-medium text-slate-900">{{ $entry->event->label() }}</span>
                                @if ($entry->subjectLabel())
                                    <span class="block text-xs text-slate-500">{{ $entry->subjectLabel() }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-slate-600">{{ $entry->actor_name ?? __('audit.system_actor') }}</td>
                            <td class="px-4 py-3">@include('settings.audit.partials.changes', ['entry' => $entry])</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{ $entries->links() }}
    @endif
</x-layouts.app>
