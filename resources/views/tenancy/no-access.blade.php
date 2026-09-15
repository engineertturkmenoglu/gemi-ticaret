<x-layouts.guest :title="__('tenancy.no_access.title')">
    <p class="text-sm text-slate-600">{{ __('tenancy.no_access.body') }}</p>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <x-button variant="secondary" class="w-full">{{ __('ui.nav.sign_out') }}</x-button>
    </form>
</x-layouts.guest>
