<x-layouts.guest :title="__('account.register.title')">
    <p class="text-sm text-slate-500">{{ __('account.register.subtitle') }}</p>

    <form method="POST" action="{{ route('register') }}" class="space-y-4"
          x-data="{ timezone: '' }" x-init="timezone = Intl.DateTimeFormat().resolvedOptions().timeZone || ''">
        @csrf
        <x-input name="company_name" :label="__('account.fields.company_name')" autocomplete="organization" required autofocus />
        <x-input name="name" :label="__('account.fields.name')" autocomplete="name" required />
        <x-input name="email" type="email" :label="__('account.fields.email')" autocomplete="email" required />
        <x-input name="password" type="password" :label="__('account.fields.password')" autocomplete="new-password" required />
        <x-input name="password_confirmation" type="password" :label="__('account.fields.password_confirmation')" autocomplete="new-password" required />

        <input type="hidden" name="timezone" x-model="timezone">
        <p class="text-xs text-slate-500" x-cloak x-show="timezone" x-text="@js(__('account.register.timezone_hint', ['timezone' => '__TZ__'])).replace('__TZ__', timezone)"></p>
        @error('timezone')
            <p class="text-sm text-red-600">{{ $message }}</p>
        @enderror

        <x-button class="w-full">{{ __('account.register.submit') }}</x-button>
    </form>

    <p class="text-center text-sm text-slate-500">
        {{ __('account.register.have_account') }}
        <a href="{{ route('login') }}" class="font-medium text-brand-600 hover:underline">{{ __('account.register.login_link') }}</a>
    </p>
</x-layouts.guest>
