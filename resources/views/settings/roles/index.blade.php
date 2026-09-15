<x-layouts.app :title="__('roles.title')">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <p class="max-w-2xl text-sm text-slate-600">{{ __('roles.subtitle') }}</p>
        @can('create', App\Models\Role::class)
            <x-button :href="route('settings.roles.create')" class="w-full sm:w-auto">{{ __('roles.create') }}</x-button>
        @endcan
    </div>


    <x-card :title="__('roles.custom_roles')" :description="__('roles.custom_roles_help')">
        @forelse ($customRoles as $role)
            @if ($loop->first) <ul class="divide-y divide-slate-100"> @endif
            <li>
                <a href="{{ route('settings.roles.show', $role) }}" class="flex flex-col gap-1 py-3 hover:bg-slate-50 sm:flex-row sm:items-center sm:justify-between sm:px-2">
                    <span class="font-medium text-slate-900">{{ $role->displayName() }}</span>
                    <span class="text-sm text-slate-500">
                        {{ trans_choice('roles.permissions_count', $role->permissions_count, ['count' => $role->permissions_count]) }}
                        · {{ trans_choice('roles.members_count', $memberCounts[$role->id] ?? 0, ['count' => $memberCounts[$role->id] ?? 0]) }}
                    </span>
                </a>
            </li>
            @if ($loop->last) </ul> @endif
        @empty
            <p class="text-sm text-slate-500">{{ __('roles.no_custom_roles') }}</p>
        @endforelse
    </x-card>

    <x-card :title="__('roles.system_roles')" :description="__('roles.system_roles_help')">
        <ul class="divide-y divide-slate-100">
            @foreach ($systemRoles as $role)
                <li>
                    <a href="{{ route('settings.roles.show', $role) }}" class="flex flex-col gap-1 py-3 hover:bg-slate-50 sm:flex-row sm:items-center sm:justify-between sm:px-2">
                        <span class="min-w-0">
                            <span class="block font-medium text-slate-900">{{ $role->displayName() }}</span>
                            <span class="block text-sm text-slate-500">{{ $role->displayDescription() }}</span>
                        </span>
                        <span class="shrink-0 text-sm text-slate-500">
                            {{ trans_choice('roles.permissions_count', $role->permissions_count, ['count' => $role->permissions_count]) }}
                            · {{ trans_choice('roles.members_count', $memberCounts[$role->id] ?? 0, ['count' => $memberCounts[$role->id] ?? 0]) }}
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
    </x-card>
</x-layouts.app>
