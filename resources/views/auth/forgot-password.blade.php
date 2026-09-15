<x-layouts.guest :title="__('account.forgot.title')">
    <p class="text-sm text-slate-500">{{ __('account.forgot.subtitle') }}</p>

    <form method="POST" action="{{ route('password.email') }}" class="space-y-4">
        @csrf
        <x-input name="email" type="email" :label="__('account.fields.email')" autocomplete="email" required autofocus />
        <x-button class="w-full">{{ __('account.forgot.submit') }}</x-button>
    </form>

    <p class="text-center text-sm">
        <a href="{{ route('login') }}" class="text-brand-600 hover:underline">{{ __('account.forgot.back_to_login') }}</a>
    </p>
</x-layouts.guest>
