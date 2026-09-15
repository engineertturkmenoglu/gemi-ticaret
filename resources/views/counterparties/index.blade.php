<x-layouts.app :title="__('counterparties.title')">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <p class="max-w-2xl text-sm text-slate-600">{{ __('counterparties.subtitle') }}</p>
        <div class="flex flex-col gap-2 sm:flex-row">
            @can('export', App\Models\Counterparty::class)
                <x-button variant="secondary" :href="route('counterparties.export')">{{ __('counterparties.export') }}</x-button>
            @endcan
            @can('create', App\Models\Counterparty::class)
                <x-button :href="route('counterparties.create')">{{ __('counterparties.new') }}</x-button>
            @endcan
        </div>
    </div>

    <form method="GET" action="{{ route('counterparties.index') }}" class="grid gap-2 sm:grid-cols-2 lg:grid-cols-[1fr_12rem_auto_auto] lg:items-end">
        <x-input name="q" type="search" :label="__('counterparties.search')" :value="$filters['q'] ?? null" />
        <x-select name="type" :label="__('counterparties.fields.types')" :options="$typeOptions" :selected="$filters['type'] ?? null" :placeholder="__('counterparties.all_types')" />
        <label class="flex min-h-11 items-center gap-2 text-sm text-slate-700">
            <input type="checkbox" name="archived" value="1" class="h-4 w-4 rounded border-slate-300" @checked($filters['archived'] ?? false)>
            {{ __('counterparties.show_archived') }}
        </label>
        <x-button variant="secondary">{{ __('ui.filter') }}</x-button>
    </form>

    @if ($counterparties->isEmpty())
        <x-card><p class="text-sm text-slate-500">{{ __('counterparties.empty') }}</p></x-card>
    @else
        <ul class="divide-y divide-slate-100 rounded-xl border border-slate-200 bg-white shadow-sm">
            @foreach ($counterparties as $counterparty)
                <li>
                    <a href="{{ route('counterparties.show', $counterparty) }}" class="flex flex-col gap-2 p-4 hover:bg-slate-50 md:flex-row md:items-center md:justify-between">
                        <div class="min-w-0">
                            <p class="truncate font-medium text-slate-900">{{ $counterparty->name }}</p>
                            <p class="truncate text-sm text-slate-500">
                                {{ $counterparty->legal_name ?? '' }}
                                @if ($counterparty->country_code) · {{ $counterparty->country_code }} @endif
                                · {{ trans_choice('counterparties.contacts_count', $counterparty->contacts_count, ['count' => $counterparty->contacts_count]) }}
                            </p>
                        </div>
                        <div class="flex flex-wrap gap-1 md:justify-end">
                            @foreach ($counterparty->types() as $type)
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ $type->label() }}</span>
                            @endforeach
                            @if ($counterparty->isArchived())
                                <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-800">{{ __('counterparties.archived') }}</span>
                            @endif
                        </div>
                    </a>
                </li>
            @endforeach
        </ul>
        {{ $counterparties->links() }}
    @endif
</x-layouts.app>
