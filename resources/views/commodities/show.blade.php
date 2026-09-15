@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
<x-layouts.app :title="$commodity->name">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <span @class([
            'self-start rounded-full px-2 py-0.5 text-xs',
            'bg-slate-100 text-slate-700' => $commodity->isGlobal(),
            'bg-brand-50 text-brand-700' => ! $commodity->isGlobal(),
        ])>{{ $commodity->isGlobal() ? __('cargo.template') : __('cargo.company_defined') }}</span>
        @can('update', $commodity)
            <x-button variant="secondary" :href="route('commodities.edit', $commodity)">{{ __('cargo.edit') }}</x-button>
        @endcan
    </div>
    @if ($commodity->isGlobal())
        <p class="text-sm text-slate-500">{{ __('cargo.template_notice') }}</p>
    @endif

    <x-card>
        <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div><dt class="text-slate-500">{{ __('cargo.fields.cargo_type') }}</dt><dd class="font-medium text-slate-800">{{ $commodity->cargo_type->label() }}</dd></div>
            <div><dt class="text-slate-500">{{ __('cargo.fields.primary_measure') }}</dt><dd class="font-medium text-slate-800">{{ $commodity->primary_measure->label() }} ({{ $commodity->default_unit->symbol() }})</dd></div>
            <div><dt class="text-slate-500">{{ __('cargo.reconciled_by') }}</dt><dd class="font-medium text-slate-800">{{ __('cargo.strategies.'.$commodity->reconciliationStrategy()->value) }}</dd></div>
            @if ($commodity->secondary_measures->isNotEmpty())
                <div><dt class="text-slate-500">{{ __('cargo.fields.secondary_measures') }}</dt><dd class="font-medium text-slate-800">{{ $commodity->secondary_measures->map->label()->implode(', ') }}</dd></div>
            @endif
            @if ($commodity->hs_code)
                <div><dt class="text-slate-500">{{ __('cargo.fields.hs_code') }}</dt><dd class="font-mono text-slate-800">{{ $commodity->hs_code }}</dd></div>
            @endif
            <div class="sm:col-span-2 lg:col-span-3 flex flex-wrap gap-2">
                @if ($commodity->quality_tracked)<span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs">{{ __('cargo.fields.quality_tracked') }}</span>@endif
                @if ($commodity->moisture_governed)<span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-800">{{ __('cargo.fields.moisture_governed') }}</span>@endif
            </div>
        </dl>
    </x-card>

    <x-card :title="__('cargo.tolerance.title')" :description="__('cargo.tolerance.help')">
        @if ($commodity->toleranceProfiles->isEmpty())
            <p class="text-sm text-slate-500">{{ __('cargo.tolerance.empty') }}</p>
        @else
            <ul class="divide-y divide-slate-100">
                @foreach ($commodity->toleranceProfiles as $profile)
                    <li class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0 text-sm">
                            <p class="font-medium text-slate-900">
                                {{ $profile->scope->label() }} ·
                                @if ($profile->load_port_id || $profile->discharge_port_id)
                                    {{ $profile->loadPort?->label() ?? __('cargo.tolerance.any_port') }} → {{ $profile->dischargePort?->label() ?? __('cargo.tolerance.any_port') }}
                                @else
                                    {{ __('cargo.tolerance.route_any') }}
                                @endif
                            </p>
                            <p class="text-slate-500">
                                {{ __('cargo.tolerance.summary', ['loss' => rtrim(rtrim($profile->expected_loss_pct, '0'), '.'), 'tolerance' => rtrim(rtrim($profile->tolerance_pct, '0'), '.')]) }}
                                @if ($profile->minimum_tolerance_base !== null)
                                    · {{ __('cargo.tolerance.minimum', ['quantity' => $quantities->format(App\Domain\Measurement\ValueObjects\Quantity::fromStorage($profile->minimum_tolerance_base, $commodity->primary_measure->dimension()), $commodity->default_unit)]) }}
                                @endif
                            </p>
                        </div>
                        @can('manageTolerances', $commodity)
                            <form method="POST" action="{{ route('tolerance-profiles.destroy', $profile) }}" onsubmit="return confirm(@js(__('cargo.tolerance.delete_confirm')))">
                                @csrf
                                @method('DELETE')
                                <x-button variant="secondary">{{ __('cargo.tolerance.delete') }}</x-button>
                            </form>
                        @endcan
                    </li>
                @endforeach
            </ul>
        @endif

        @can('manageTolerances', $commodity)
            <div x-data="{ open: @js($errors->any()) }" class="mt-4 border-t border-slate-100 pt-4">
                <x-button type="button" variant="secondary" @click="open = !open">{{ __('cargo.tolerance.add') }}</x-button>
                <form x-cloak x-show="open" method="POST" action="{{ route('tolerance-profiles.store', $commodity) }}" class="mt-4 space-y-4">
                    @csrf
                    <div class="grid gap-4 md:grid-cols-3">
                        <x-select name="scope" :label="__('cargo.tolerance.fields.scope')" :options="$scopes" selected="operation" />
                        <x-select name="load_port" :label="__('cargo.tolerance.fields.load_port')" :options="$ports" :placeholder="__('cargo.tolerance.any_port')" />
                        <x-select name="discharge_port" :label="__('cargo.tolerance.fields.discharge_port')" :options="$ports" :placeholder="__('cargo.tolerance.any_port')" />
                        <x-input name="expected_loss_pct" inputmode="decimal" :label="__('cargo.tolerance.fields.expected_loss_pct')" value="0" required />
                        <x-input name="tolerance_pct" inputmode="decimal" :label="__('cargo.tolerance.fields.tolerance_pct')" required />
                        <div class="grid grid-cols-[1fr_8rem] gap-2">
                            <x-input name="minimum_tolerance" inputmode="decimal" :label="__('cargo.tolerance.fields.minimum_tolerance')" optional />
                            <x-select name="minimum_tolerance_unit" :label="__('cargo.tolerance.fields.minimum_tolerance_unit')" :options="$units" :selected="$commodity->default_unit->value" />
                        </div>
                    </div>
                    <x-button>{{ __('ui.save') }}</x-button>
                </form>
            </div>
        @endcan
    </x-card>
</x-layouts.app>
