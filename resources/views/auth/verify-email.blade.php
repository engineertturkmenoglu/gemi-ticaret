<x-layouts.guest :title="__('account.verify.title')">
    <p class="text-sm text-slate-600">{{ __('account.verify.body', ['email' => auth()->user()?->email]) }}</p>

    <div class="flex flex-wrap items-center justify-between gap-3">
        <form method="POST" action="{{ route('verification.send') }}">
            @csrf
            <x-button>{{ __('account.verify.resend') }}</x-button>
        </form>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-button variant="link">{{ __('ui.nav.sign_out') }}</x-button>
        </form>
    </div>
</x-layouts.guest>
