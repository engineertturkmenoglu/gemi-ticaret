<x-layouts.app :title="__('dashboard.title')">
    <p class="text-lg font-semibold text-slate-900">{{ __('dashboard.greeting', ['name' => $user->name]) }}</p>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-card :title="__('dashboard.attention.title')" class="lg:col-span-2">
            <ul class="space-y-3">
                @unless ($user->hasConfirmedTwoFactor())
                    <li class="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 sm:flex-row sm:items-center sm:justify-between">
                        <span class="text-sm text-amber-900">{{ __('dashboard.attention.two_factor') }}</span>
                        <x-button variant="secondary" :href="route('account.profile').'#two-factor'">{{ __('dashboard.attention.two_factor_action') }}</x-button>
                    </li>
                @endunless
                @if ($operationsAttention === null)
                    <li class="rounded-lg border border-slate-200 p-3 text-sm text-slate-600">{{ __('dashboard.attention.none') }}</li>
                @elseif ($operationsAttention > 0)
                    <li class="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 sm:flex-row sm:items-center sm:justify-between">
                        <span class="text-sm font-medium text-amber-900">{{ trans_choice('operations.attention_banner', $operationsAttention, ['count' => $operationsAttention]) }}</span>
                        <x-button variant="secondary" :href="route('operations.index', ['attention' => 1])">{{ __('operations.show_attention') }}</x-button>
                    </li>
                @elseif ($openOperations === 0)
                    <li class="rounded-lg border border-slate-200 p-3 text-sm text-slate-600">{{ __('dashboard.attention.no_operations') }}</li>
                @else
                    <li class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ __('operations.attention_none') }}</li>
                @endif
            </ul>
        </x-card>

        <x-card :title="__('dashboard.company.title')">
            <p class="font-semibold text-slate-900">{{ $company->name }}</p>
            <dl class="mt-3 grid grid-cols-1 gap-3 text-sm">
                <div>
                    <dt class="text-slate-500">{{ __('dashboard.company.locale') }}</dt>
                    <dd class="font-medium text-slate-800">{{ config('cargoflow.locales.'.$company->default_locale.'.native', $company->default_locale) }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ __('dashboard.company.timezone') }}</dt>
                    <dd class="font-medium text-slate-800">{{ $company->default_timezone }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ __('dashboard.company.currency') }}</dt>
                    <dd class="font-medium text-slate-800">{{ $company->reporting_currency }} — {{ \Symfony\Component\Intl\Currencies::getName($company->reporting_currency, app()->getLocale()) }}</dd>
                </div>
                <div>
                    <dt class="text-slate-500">{{ __('dashboard.company.units') }}</dt>
                    <dd class="font-medium text-slate-800">{{ $company->mass_unit->label() }} · {{ $company->volume_unit->label() }}</dd>
                </div>
            </dl>
        </x-card>
    </div>
</x-layouts.app>
