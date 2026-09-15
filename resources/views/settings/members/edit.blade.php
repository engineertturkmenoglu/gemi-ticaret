<x-layouts.app :title="__('members.edit.title')">
    <x-card>
        <p class="text-lg font-semibold text-slate-900">{{ $member->user->name }} @if ($isSelf)<span class="text-sm font-normal text-slate-500">({{ __('members.you') }})</span>@endif</p>
        <p class="text-sm text-slate-500">{{ $member->user->email }}</p>
        <p class="mt-2 text-sm text-slate-600">
            {{ __('members.status.'.$member->status->value) }} · {{ __('members.joined') }} <x-datetime :value="$member->joined_at" />
        </p>
    </x-card>

    @error('member')
        <div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>
    @enderror

    <form method="POST" action="{{ route('settings.members.roles.update', $member) }}">
        @csrf
        @method('PUT')
        <x-card :title="__('members.roles')" :description="__('members.edit.roles_help')">
            @include('settings.members.partials.role-checkboxes', ['roles' => $roles, 'checked' => old('roles', $assigned), 'grantable' => $grantable])
            <div class="mt-4">
                <x-button>{{ __('members.edit.save_roles') }}</x-button>
            </div>
        </x-card>
    </form>

    @unless ($isSelf)
        <x-card :title="$member->status->value === 'active' ? __('members.edit.suspend') : __('members.edit.reactivate')" :description="__('members.edit.suspend_help')">
            @if ($member->status->value === 'active')
                <form method="POST" action="{{ route('settings.members.suspend', $member) }}" onsubmit="return confirm(@js(__('members.edit.suspend_confirm')))">
                    @csrf
                    <x-button variant="danger">{{ __('members.edit.suspend') }}</x-button>
                </form>
            @else
                <form method="POST" action="{{ route('settings.members.reactivate', $member) }}">
                    @csrf
                    <x-button>{{ __('members.edit.reactivate') }}</x-button>
                </form>
            @endif
        </x-card>
    @endunless
</x-layouts.app>
