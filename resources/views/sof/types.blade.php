<x-layouts.app :title="__('sof.types_title')">
    <p class="max-w-3xl text-sm text-slate-600">{{ __('sof.types_subtitle') }}</p>

    @can('create', App\Models\SofEventType::class)
        <x-card :title="__('sof.add_type')">
            <form method="POST" action="{{ route('settings.sof-event-types.store') }}" class="grid gap-3 md:grid-cols-[1fr_12rem_12rem_auto_auto] md:items-end">
                @csrf
                <x-input id="new-type-name" name="name" :label="__('sof.fields.name')" required />
                <x-select id="new-type-category" name="category" :label="__('sof.fields.category')" :options="$categories" selected="stoppage" />
                <x-select id="new-type-laytime" name="laytime_effect" :label="__('laytime.fields.effect')" :options="collect(App\Domain\Laytime\Enums\LaytimeEffect::cases())->mapWithKeys(fn ($e) => [$e->value => $e->label()])->all()" selected="counts" />
                <label class="flex min-h-11 items-center gap-2 text-sm text-slate-700">
                    <input type="checkbox" name="is_period" value="1" class="h-4 w-4 rounded border-slate-300" checked>
                    {{ __('sof.fields.is_period') }}
                </label>
                <x-button>{{ __('ui.save') }}</x-button>
            </form>
        </x-card>
    @endcan

    <x-card :title="__('sof.custom_types')">
        @forelse ($customTypes as $type)
            @if ($loop->first) <ul class="divide-y divide-slate-100"> @endif
            <li class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                <div class="text-sm">
                    <p class="font-medium {{ $type->is_active ? 'text-slate-900' : 'text-slate-400 line-through' }}">{{ $type->label() }}</p>
                    <p class="text-slate-500">{{ $type->category->label() }} · {{ $type->is_period ? __('sof.period') : __('sof.instant') }} · {{ __('laytime.effect_line', ['effect' => $type->laytime_effect->label()]) }}</p>
                </div>
                @can('update', $type)
                    <form method="POST" action="{{ route('settings.sof-event-types.update', $type) }}">
                        @csrf
                        @method('PUT')
                        <input type="hidden" name="name" value="{{ $type->name }}">
                        <input type="hidden" name="category" value="{{ $type->category->value }}">
                        <input type="hidden" name="is_period" value="{{ $type->is_period ? 1 : 0 }}">
                        <input type="hidden" name="laytime_effect" value="{{ $type->laytime_effect->value }}">
                        <input type="hidden" name="is_active" value="{{ $type->is_active ? 0 : 1 }}">
                        <x-button variant="secondary">{{ $type->is_active ? __('sof.inactive') : __('sof.active') }}</x-button>
                    </form>
                @endcan
            </li>
            @if ($loop->last) </ul> @endif
        @empty
            <p class="text-sm text-slate-500">{{ __('sof.no_custom_types') }}</p>
        @endforelse
    </x-card>

    <x-card :title="__('sof.system_types')">
        <ul class="divide-y divide-slate-100">
            @foreach ($systemTypes as $type)
                <li class="flex flex-col gap-1 py-2 text-sm sm:flex-row sm:items-center sm:justify-between">
                    <span class="font-medium text-slate-900">{{ $type->label() }}</span>
                    <span class="text-slate-500">
                        {{ $type->category->label() }} · {{ $type->is_period ? __('sof.period') : __('sof.instant') }}
                        @if ($type->milestone) · {{ __('sof.milestone') }} @endif
                        @if ($type->is_period) · {{ __('laytime.effect_line', ['effect' => $type->laytime_effect->label()]) }} @endif
                    </span>
                </li>
            @endforeach
        </ul>
    </x-card>
</x-layouts.app>
