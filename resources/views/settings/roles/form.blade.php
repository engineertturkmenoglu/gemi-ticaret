<x-layouts.app :title="$role ? __('roles.edit') : __('roles.create')">
    <form method="POST" action="{{ $role ? route('settings.roles.update', $role) : route('settings.roles.store') }}" class="space-y-6">
        @csrf
        @if ($role)
            @method('PUT')
        @endif

        <x-card>
            <div class="grid gap-4 md:grid-cols-2">
                <x-input name="name" :label="__('roles.fields.name')" :value="$role?->name" maxlength="100" required />
                <x-input name="description" :label="__('roles.fields.description')" :value="$role?->description" maxlength="500" optional />
            </div>
        </x-card>

        <div>
            <h2 class="text-base font-semibold text-slate-900">{{ __('roles.fields.permissions') }}</h2>
            <p class="mt-1 text-sm text-slate-500">{{ __('roles.permissions_help') }}</p>
            @error('permissions')
                <p role="alert" class="mt-2 text-sm text-red-600">{{ $message }}</p>
            @enderror
            @error('permissions.*')
                <p role="alert" class="mt-2 text-sm text-red-600">{{ $message }}</p>
            @enderror
        </div>

        @php
            $checked = old('permissions', $assigned);
        @endphp

        <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach ($groups as $module => $permissions)
                <fieldset class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm" x-data>
                    <legend class="px-1 text-sm font-semibold text-slate-900">{{ __('permissions.modules.'.$module) }}</legend>
                    <ul class="mt-2 space-y-1">
                        @foreach ($permissions as $permission)
                            @php
                                $canGrant = in_array($permission->value, $grantable, true);
                            @endphp
                            <li>
                                <label @class([
                                    'flex min-h-11 items-start gap-3 rounded-lg px-2 py-2 text-sm',
                                    'cursor-pointer hover:bg-slate-50' => $canGrant,
                                    'cursor-not-allowed text-slate-400' => ! $canGrant,
                                ]) @unless ($canGrant) title="{{ __('roles.not_grantable') }}" @endunless>
                                    <input type="checkbox" name="permissions[]" value="{{ $permission->value }}"
                                           class="mt-0.5 h-4 w-4 shrink-0 rounded border-slate-300 text-brand-600"
                                           @checked(in_array($permission->value, (array) $checked, true))
                                           @disabled(! $canGrant)>
                                    <span>{{ $permission->label() }}
                                        @unless ($canGrant)<span class="sr-only">({{ __('roles.not_grantable') }})</span>@endunless
                                    </span>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                </fieldset>
            @endforeach
        </div>

        <div class="sticky bottom-0 -mx-4 flex flex-col gap-2 border-t border-slate-200 bg-white/95 px-4 py-3 backdrop-blur sm:static sm:mx-0 sm:flex-row sm:border-0 sm:bg-transparent sm:p-0">
            <x-button>{{ __('ui.save') }}</x-button>
            <x-button variant="secondary" :href="$role ? route('settings.roles.show', $role) : route('settings.roles.index')">{{ __('ui.cancel') }}</x-button>
        </div>
    </form>
</x-layouts.app>
