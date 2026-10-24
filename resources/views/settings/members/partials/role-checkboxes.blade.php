@error('roles')
    <p role="alert" class="mb-2 text-sm text-red-600">{{ $message }}</p>
@enderror
<ul class="grid gap-1 md:grid-cols-2">
    @foreach ($roles as $role)
        @php
            $canGrant = in_array($role->ulid, $grantable, true);
        @endphp
        <li>
            <label @class([
                'flex min-h-11 items-start gap-3 rounded-lg px-2 py-2 text-sm',
                'cursor-pointer hover:bg-slate-50' => $canGrant,
                'cursor-not-allowed text-slate-400' => ! $canGrant,
            ])>
                <input type="checkbox" name="roles[]" value="{{ $role->ulid }}" class="mt-0.5 h-4 w-4 shrink-0 rounded border-slate-300 text-brand-600"
                       @checked(in_array($role->ulid, (array) $checked, true)) @disabled(! $canGrant)>
                <span>
                    <span class="block font-medium {{ $canGrant ? 'text-slate-900' : '' }}">{{ $role->displayName() }}</span>
                    @if ($role->displayDescription())
                        <span class="block text-xs text-slate-500">{{ $role->displayDescription() }}</span>
                    @endif
                </span>
            </label>
        </li>
    @endforeach
</ul>
