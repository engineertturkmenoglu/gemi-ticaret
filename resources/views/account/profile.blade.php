<x-layouts.app :title="__('account.profile.title')">
    <div class="grid gap-6 xl:grid-cols-2">
        <x-card :title="__('account.profile.information')" :description="__('account.profile.information_help')">
            <form method="POST" action="{{ route('user-profile-information.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <x-input name="name" :label="__('account.fields.name')" :value="$user->name" bag="updateProfileInformation" autocomplete="name" required />
                <x-input name="email" type="email" :label="__('account.fields.email')" :value="$user->email" bag="updateProfileInformation" autocomplete="email" required />
                @unless ($user->hasVerifiedEmail())
                    <p class="text-sm text-amber-700">{{ __('account.profile.email_unverified') }}</p>
                @endunless
                <x-select name="locale" :label="__('account.fields.locale')" :options="$localeOptions" :selected="$user->locale"
                          :placeholder="__('ui.inherit_company_default', ['value' => $localeOptions[$company->default_locale] ?? $company->default_locale])"
                          :hint="__('account.profile.locale_help')" bag="updateProfileInformation" />
                <x-select name="timezone" :label="__('account.fields.timezone')" :options="$timezoneOptions" :selected="$user->timezone"
                          :placeholder="__('ui.inherit_company_default', ['value' => $company->default_timezone])"
                          :hint="__('account.profile.timezone_help')" bag="updateProfileInformation" />
                <x-button>{{ __('ui.save') }}</x-button>
            </form>
        </x-card>

        <x-card :title="__('account.profile.password')" :description="__('account.profile.password_help')">
            <form method="POST" action="{{ route('user-password.update') }}" class="space-y-4">
                @csrf
                @method('PUT')
                <x-input name="current_password" type="password" :label="__('account.fields.current_password')" bag="updatePassword" autocomplete="current-password" required />
                <x-input name="password" type="password" :label="__('account.fields.new_password')" bag="updatePassword" autocomplete="new-password" required />
                <x-input name="password_confirmation" type="password" :label="__('account.fields.password_confirmation')" bag="updatePassword" autocomplete="new-password" required />
                <x-button>{{ __('ui.save') }}</x-button>
            </form>
        </x-card>

        <x-card id="two-factor" :title="__('account.two_factor.title')" :description="__('account.two_factor.help')" class="xl:col-span-2">
            @if ($user->hasConfirmedTwoFactor())
                <p class="text-sm font-medium text-emerald-700">{{ __('account.two_factor.status_enabled') }}</p>

                @if ($showRecoveryCodes)
                    <div class="mt-4">
                        <h3 class="text-sm font-semibold text-slate-900">{{ __('account.two_factor.recovery_codes') }}</h3>
                        <p class="mt-1 text-sm text-slate-500">{{ __('account.two_factor.recovery_help') }}</p>
                        <ul class="mt-3 grid grid-cols-1 gap-2 rounded-lg bg-slate-100 p-3 font-mono text-sm sm:grid-cols-2">
                            @foreach ($user->recoveryCodes() as $code)
                                <li class="break-all">{{ $code }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <div class="mt-4 flex flex-col gap-3 sm:flex-row">
                    <form method="POST" action="{{ route('two-factor.recovery-codes') }}">
                        @csrf
                        <x-button variant="secondary" class="w-full sm:w-auto">{{ __('account.two_factor.regenerate') }}</x-button>
                    </form>
                    <form method="POST" action="{{ route('two-factor.disable') }}">
                        @csrf
                        @method('DELETE')
                        <x-button variant="danger" class="w-full sm:w-auto">{{ __('account.two_factor.disable') }}</x-button>
                    </form>
                </div>
            @elseif ($twoFactorPending)
                <p class="text-sm font-medium text-amber-700">{{ __('account.two_factor.status_pending') }}</p>
                <p class="mt-2 text-sm text-slate-600">{{ __('account.two_factor.scan') }}</p>
                <div class="mt-4 flex flex-col gap-4 sm:flex-row sm:items-start">
                    <div class="w-48 max-w-full rounded-lg bg-white p-2 ring-1 ring-slate-200 [&>svg]:h-auto [&>svg]:w-full">{!! $user->twoFactorQrCodeSvg() !!}</div>
                    <div class="min-w-0 flex-1 space-y-4">
                        <div>
                            <p class="text-sm font-medium text-slate-700">{{ __('account.two_factor.setup_key') }}</p>
                            <p class="mt-1 break-all font-mono text-sm text-slate-900">{{ decrypt((string) $user->two_factor_secret) }}</p>
                        </div>
                        <form method="POST" action="{{ route('two-factor.confirm') }}" class="space-y-3">
                            @csrf
                            <x-input name="code" :label="__('account.fields.code')" bag="confirmTwoFactorAuthentication" inputmode="numeric" autocomplete="one-time-code" required />
                            <x-button>{{ __('account.two_factor.confirm') }}</x-button>
                        </form>
                    </div>
                </div>
            @else
                <p class="text-sm text-slate-600">{{ __('account.two_factor.status_disabled') }}</p>
                <form method="POST" action="{{ route('two-factor.enable') }}" class="mt-4">
                    @csrf
                    <x-button>{{ __('account.two_factor.enable') }}</x-button>
                </form>
            @endif
        </x-card>
    </div>
</x-layouts.app>
