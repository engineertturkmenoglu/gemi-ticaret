<x-layouts.guest :title="__('account.login.title')">
    <p class="text-sm text-slate-500">{{ __('account.login.subtitle') }}</p>

    <form method="POST" action="{{ route('login') }}" class="space-y-4">
        @csrf
        <x-input name="email" type="email" :label="__('account.fields.email')" autocomplete="username" required autofocus />
        <x-input name="password" type="password" :label="__('account.fields.password')" autocomplete="current-password" required />

        <div class="flex flex-wrap items-center justify-between gap-2">
            <label class="inline-flex min-h-11 items-center gap-2 text-sm text-slate-700">
                <input type="checkbox" name="remember" value="1" class="h-4 w-4 rounded border-slate-300 text-brand-600" @checked(old('remember'))>
                {{ __('account.fields.remember') }}
            </label>
            <a href="{{ route('password.request') }}" class="text-sm text-brand-600 hover:underline">{{ __('account.login.forgot') }}</a>
        </div>

        <x-button class="w-full">{{ __('account.login.submit') }}</x-button>
    </form>

    <p class="text-center text-sm text-slate-500">
        {{ __('account.login.no_account') }}
        <a href="{{ route('register') }}" class="font-medium text-brand-600 hover:underline">{{ __('account.login.register_link') }}</a>
    </p>
</x-layouts.guest>
