<x-layouts.app :title="__('company_settings.title')">
    <form method="POST" action="{{ route('settings.company.update') }}" class="space-y-6">
        @csrf
        @method('PUT')

        <x-card :title="__('company_settings.sections.identity')">
            <div class="grid gap-4 md:grid-cols-2">
                <x-input name="name" :label="__('company_settings.fields.name')" :value="$company->name" maxlength="150" required />
                <x-select name="country_code" :label="__('company_settings.fields.country_code')" :options="$countries" :selected="$company->country_code" :placeholder="__('ui.none')" />
            </div>
        </x-card>

        <x-card :title="__('company_settings.sections.regional')" :description="__('company_settings.sections.regional_help')">
            <div class="grid gap-4 md:grid-cols-2">
                <x-select name="default_locale" :label="__('company_settings.fields.default_locale')" :options="$locales" :selected="$company->default_locale" :hint="__('company_settings.hints.default_locale')" />
                <x-select name="default_timezone" :label="__('company_settings.fields.default_timezone')" :options="$timezones" :selected="$company->default_timezone" :hint="__('company_settings.hints.default_timezone')" />
            </div>
        </x-card>

        <x-card :title="__('company_settings.sections.figures')" :description="__('company_settings.sections.figures_help')">
            <div class="grid gap-4 md:grid-cols-3">
                <x-select name="reporting_currency" :label="__('company_settings.fields.reporting_currency')" :options="$currencies" :selected="$company->reporting_currency" :hint="__('company_settings.hints.reporting_currency')" />
                <x-select name="mass_unit" :label="__('company_settings.fields.mass_unit')" :options="$massUnits" :selected="$company->mass_unit->value" />
                <x-select name="volume_unit" :label="__('company_settings.fields.volume_unit')" :options="$volumeUnits" :selected="$company->volume_unit->value" />
            </div>
        </x-card>

        <div class="flex flex-col gap-2 sm:flex-row">
            <x-button>{{ __('ui.save') }}</x-button>
        </div>
    </form>
</x-layouts.app>
