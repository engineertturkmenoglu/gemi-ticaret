<x-layouts.app :title="$role->displayName()">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <span @class([
                'inline-flex rounded-full px-2 py-0.5 text-xs font-medium',
                'bg-slate-100 text-slate-700' => $role->is_system,
                'bg-brand-50 text-brand-700' => ! $role->is_system,
            ])>{{ $role->is_system ? __('roles.built_in') : __('roles.custom') }}</span>
            @if ($role->displayDescription())
                <p class="mt-2 max-w-2xl text-sm text-slate-600">{{ $role->displayDescription() }}</p>
            @endif
            @if ($role->is_system)
                <p class="mt-1 text-xs text-slate-500">{{ __('roles.read_only_notice') }}</p>
            @endif
        </div>

        @if ($canEdit)
            <div class="flex flex-col gap-2 sm:flex-row">
                <x-button variant="secondary" :href="route('settings.roles.edit', $role)">{{ __('roles.edit') }}</x-button>
                <form method="POST" action="{{ route('settings.roles.destroy', $role) }}" onsubmit="return confirm(@js(__('roles.delete_confirm')))">
                    @csrf
                    @method('DELETE')
                    <x-button variant="danger" class="w-full">{{ __('roles.delete') }}</x-button>
                </form>
            </div>
        @endif
    </div>

    @error('role')
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
    @enderror

    <div class="grid gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($groups as $module => $permissions)
            <x-card :title="__('permissions.modules.'.$module)">
                <ul class="space-y-2 text-sm">
                    @foreach ($permissions as $permission)
                        @php
                            $has = in_array($permission->value, $assigned, true);
                        @endphp
                        <li class="flex items-start gap-2 {{ $has ? 'text-slate-900' : 'text-slate-400' }}">
                            <span aria-hidden="true" class="mt-0.5 w-4 shrink-0">{{ $has ? '✓' : '–' }}</span>
                            <span><span class="sr-only">{{ $has ? '✓' : '–' }}</span>{{ $permission->label() }}</span>
                        </li>
                    @endforeach
                </ul>
            </x-card>
        @endforeach
    </div>
</x-layouts.app>
