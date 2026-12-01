<x-layouts.guest :title="__('account.login.title')">
    <p class="text-sm text-slate-500">{{ __('account.login.subtitle') }}</p>

    @if (config('app.demo_login'))
        <div class="rounded-lg border border-brand-100 bg-brand-50/60 p-4" x-data>
            <div class="flex items-start justify-between gap-3">
                <div class="min-w-0">
                    <p class="text-xs font-semibold uppercase tracking-wider text-brand-700">{{ __('account.login.demo_title') }}</p>
                    <p class="mt-2 text-sm text-slate-700">
                        {{ __('account.fields.email') }}: <span class="select-all font-mono font-semibold text-slate-900">owner@atlas-commodities.test</span><br>
                        {{ __('account.fields.password') }}: <span class="select-all font-mono font-semibold text-slate-900">password</span>
                    </p>
                    <p class="mt-1 text-xs text-slate-500">{{ __('account.login.demo_hint') }}</p>
                </div>
                <button type="button"
                        x-on:click="document.querySelector('[name=email]').value = 'owner@atlas-commodities.test'; document.querySelector('[name=password]').value = 'password'"
                        class="min-h-11 shrink-0 rounded-md bg-white px-3 text-xs font-semibold text-brand-700 ring-1 ring-brand-200 transition hover:bg-brand-100">
                    {{ __('account.login.demo_fill') }}
                </button>
            </div>
        </div>
    @endif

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
