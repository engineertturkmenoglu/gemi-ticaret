<x-layouts.guest :title="__('account.confirm_password.title')">
    <p class="text-sm text-slate-600">{{ __('account.confirm_password.body') }}</p>

    <form method="POST" action="{{ route('password.confirm') }}" class="space-y-4">
        @csrf
        <x-input name="password" type="password" :label="__('account.fields.password')" autocomplete="current-password" required autofocus />
        <x-button class="w-full">{{ __('ui.confirm') }}</x-button>
    </form>
</x-layouts.guest>
