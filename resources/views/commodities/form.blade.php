<x-layouts.app :title="$commodity ? __('cargo.edit') : __('cargo.new')">
    <form method="POST" action="{{ $commodity ? route('commodities.update', $commodity) : route('commodities.store') }}" class="space-y-6">
        @csrf
        @if ($commodity) @method('PUT') @endif
        <x-card>
            <div class="grid gap-4 md:grid-cols-2">
                <x-input name="name" :label="__('cargo.fields.name')" :value="$commodity?->name" required />
                <x-input name="hs_code" :label="__('cargo.fields.hs_code')" :value="$commodity?->hs_code" optional />
                <x-select name="cargo_type" :label="__('cargo.fields.cargo_type')" :options="$typeOptions" :selected="$commodity?->cargo_type->value ?? 'bulk_dry'" />
                <x-select name="primary_measure" :label="__('cargo.fields.primary_measure')" :options="$measureOptions" :selected="$commodity?->primary_measure->value ?? 'weight'" :hint="__('cargo.hints.primary_measure')" />
                <x-select name="default_unit" :label="__('cargo.fields.default_unit')" :options="$unitOptions" :selected="$commodity?->default_unit->value ?? 't'" />
            </div>
        </x-card>

        <x-card :title="__('cargo.fields.secondary_measures')">
            @error('secondary_measures') <p role="alert" class="mb-2 text-sm text-red-600">{{ $message }}</p> @enderror
            @php
                $secondary = (array) old('secondary_measures', $commodity?->secondary_measures->map->value->all() ?? []);
            @endphp
            <div class="grid grid-cols-1 gap-1 sm:grid-cols-4">
                @foreach ($measureOptions as $value => $label)
                    <label class="flex min-h-11 items-center gap-3 rounded-lg px-2 text-sm hover:bg-slate-50">
                        <input type="checkbox" name="secondary_measures[]" value="{{ $value }}" class="h-4 w-4 rounded border-slate-300" @checked(in_array($value, $secondary, true))>
                        {{ $label }}
                    </label>
                @endforeach
            </div>
            <div class="mt-4 space-y-1">
                @foreach (['quality_tracked', 'moisture_governed'] as $flag)
                    <label class="flex min-h-11 items-start gap-3 rounded-lg px-2 py-2 text-sm hover:bg-slate-50">
                        <input type="hidden" name="{{ $flag }}" value="0">
                        <input type="checkbox" name="{{ $flag }}" value="1" class="mt-0.5 h-4 w-4 rounded border-slate-300" @checked(old($flag, $commodity?->{$flag}))>
                        <span>{{ __('cargo.fields.'.$flag) }}
                            @if ($flag === 'moisture_governed')<span class="block text-xs text-slate-500">{{ __('cargo.hints.moisture_governed') }}</span>@endif
                        </span>
                    </label>
                    @error($flag) <p role="alert" class="px-2 text-sm text-red-600">{{ $message }}</p> @enderror
                @endforeach
            </div>
        </x-card>

        <div class="flex flex-col gap-2 sm:flex-row">
            <x-button>{{ __('ui.save') }}</x-button>
            <x-button variant="secondary" :href="$commodity ? route('commodities.show', $commodity) : route('commodities.index')">{{ __('ui.cancel') }}</x-button>
        </div>
    </form>
</x-layouts.app>
