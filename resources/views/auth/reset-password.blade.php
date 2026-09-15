<x-layouts.guest :title="__('account.reset.title')">
    <form method="POST" action="{{ route('password.update') }}" class="space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">
        <x-input name="email" type="email" :label="__('account.fields.email')" :value="$request->string('email')->toString()" autocomplete="username" required />
        <x-input name="password" type="password" :label="__('account.fields.new_password')" autocomplete="new-password" required autofocus />
        <x-input name="password_confirmation" type="password" :label="__('account.fields.password_confirmation')" autocomplete="new-password" required />
        <x-button class="w-full">{{ __('account.reset.submit') }}</x-button>
    </form>
</x-layouts.guest>
