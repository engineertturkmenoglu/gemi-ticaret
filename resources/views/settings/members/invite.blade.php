<x-layouts.app :title="__('members.invite_form.title')">
    <form method="POST" action="{{ route('settings.invitations.store') }}" class="space-y-6">
        @csrf
        <x-card :description="__('members.invite_form.help')">
            <x-input name="email" type="email" :label="__('members.invite_form.email')" autocomplete="off" required autofocus />
        </x-card>

        <x-card :title="__('members.invite_form.roles')" :description="__('members.invite_form.roles_help')">
            @include('settings.members.partials.role-checkboxes', ['roles' => $roles, 'checked' => old('roles', []), 'grantable' => $roles->pluck('ulid')->all()])
        </x-card>

        <div class="flex flex-col gap-2 sm:flex-row">
            <x-button>{{ __('members.invite_form.submit') }}</x-button>
            <x-button variant="secondary" :href="route('settings.members.index')">{{ __('ui.cancel') }}</x-button>
        </div>
    </form>
</x-layouts.app>
