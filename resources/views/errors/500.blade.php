<x-layouts.guest :title="__('errors.500.title')">
    <p class="text-sm text-slate-600">{{ __('errors.500.body') }}</p>
    <x-button variant="secondary" :href="url('/dashboard')" class="w-full">{{ __('errors.home') }}</x-button>
</x-layouts.guest>
