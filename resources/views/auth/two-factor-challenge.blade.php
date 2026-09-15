<x-layouts.guest :title="__('account.two_factor_challenge.title')">
    <div x-data="{ recovery: @js($errors->has('recovery_code')) }" class="space-y-4">
        <p class="text-sm text-slate-600" x-show="!recovery">{{ __('account.two_factor_challenge.body_code') }}</p>
        <p class="text-sm text-slate-600" x-cloak x-show="recovery">{{ __('account.two_factor_challenge.body_recovery') }}</p>

        <form method="POST" action="{{ route('two-factor.login') }}" class="space-y-4">
            @csrf
            <div x-show="!recovery">
                <x-input name="code" :label="__('account.fields.code')" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]*" x-bind:disabled="recovery" autofocus />
            </div>
            <div x-cloak x-show="recovery">
                <x-input name="recovery_code" :label="__('account.fields.recovery_code')" autocomplete="one-time-code" x-bind:disabled="!recovery" />
            </div>
            <x-button class="w-full">{{ __('account.two_factor_challenge.submit') }}</x-button>
        </form>

        <button type="button" class="text-sm text-brand-600 hover:underline" @click="recovery = !recovery">
            <span x-show="!recovery">{{ __('account.two_factor_challenge.use_recovery') }}</span>
            <span x-cloak x-show="recovery">{{ __('account.two_factor_challenge.use_code') }}</span>
        </button>
    </div>
</x-layouts.guest>
