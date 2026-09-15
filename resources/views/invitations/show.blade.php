<x-layouts.guest :title="__('members.accept.title', ['company' => $invitation->company->name])">
    <p class="text-sm text-slate-600">{{ __('members.accept.body', ['inviter' => $invitation->invitedBy?->name ?? $invitation->company->name, 'email' => $invitation->email, 'company' => $invitation->company->name]) }}</p>

    @error('invitation')
        <p role="alert" class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-800">{{ $message }}</p>
    @enderror

    @if ($user && $emailMatches)
        <p class="text-sm text-slate-500">{{ __('members.accept.signed_in_as', ['email' => $user->email]) }}</p>
        <form method="POST" action="{{ route('invitations.accept', $invitation->ulid) }}">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <x-button class="w-full">{{ __('members.accept.accept') }}</x-button>
        </form>
    @elseif ($user)
        <p class="text-sm text-amber-800">{{ __('members.accept.wrong_account', ['email' => $invitation->email]) }}</p>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <x-button variant="secondary" class="w-full">{{ __('ui.nav.sign_out') }}</x-button>
        </form>
    @elseif ($accountExists)
        <p class="text-sm text-slate-600">{{ __('members.accept.sign_in_help', ['email' => $invitation->email]) }}</p>
        <x-button :href="route('login')" class="w-full">{{ __('members.accept.sign_in') }}</x-button>
    @else
        <h2 class="text-base font-semibold text-slate-900">{{ __('members.accept.create_account') }}</h2>
        <form method="POST" action="{{ route('invitations.register', $invitation->ulid) }}" class="space-y-4">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <x-input name="invited_email" type="email" :label="__('account.fields.email')" :value="$invitation->email" disabled />
            <x-input name="name" :label="__('account.fields.name')" autocomplete="name" required autofocus />
            <x-input name="password" type="password" :label="__('account.fields.password')" autocomplete="new-password" required />
            <x-input name="password_confirmation" type="password" :label="__('account.fields.password_confirmation')" autocomplete="new-password" required />
            <x-button class="w-full">{{ __('members.accept.accept') }}</x-button>
        </form>
    @endif
</x-layouts.guest>
