<x-layouts.app :title="__('members.title')">
    <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
        <p class="max-w-2xl text-sm text-slate-600">{{ __('members.subtitle') }}</p>
        @can('create', App\Models\CompanyInvitation::class)
            <x-button :href="route('settings.invitations.create')" class="w-full sm:w-auto">{{ __('members.invite') }}</x-button>
        @endcan
    </div>

    <form method="GET" action="{{ route('settings.members.index') }}" class="surface grid gap-3 p-4 sm:p-5 sm:grid-cols-[1fr_12rem_auto] sm:items-end">
        <x-input name="q" type="search" :label="__('members.search')" :value="$filters['q'] ?? null" />
        <x-select name="status" :label="__('members.status_label')" :placeholder="__('members.all_statuses')" :selected="$filters['status'] ?? null"
                  :options="['active' => __('members.status.active'), 'suspended' => __('members.status.suspended')]" />
        <x-button variant="secondary">{{ __('ui.filter') }}</x-button>
    </form>

    @if ($invitations->isNotEmpty())
        <x-card :title="__('members.pending_invitations')">
            <ul class="divide-y divide-slate-100">
                @foreach ($invitations as $invitation)
                    <li class="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                        <div class="min-w-0">
                            <p class="truncate font-medium text-slate-900">{{ $invitation->email }}</p>
                            <p class="text-xs text-slate-500">
                                {{ __('members.invited_by', ['name' => $invitation->invitedBy?->name ?? __('audit.system_actor')]) }}
                                · {{ __('members.expires') }} <x-datetime :value="$invitation->expires_at" />
                            </p>
                        </div>
                        <form method="POST" action="{{ route('settings.invitations.destroy', $invitation) }}" onsubmit="return confirm(@js(__('members.revoke_confirm')))">
                            @csrf
                            @method('DELETE')
                            <x-button variant="secondary" class="w-full sm:w-auto">{{ __('members.revoke') }}</x-button>
                        </form>
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    @if ($members->isEmpty())
        <x-card><p class="text-sm text-slate-500">{{ __('members.empty') }}</p></x-card>
    @else
        <ul class="divide-y divide-slate-100 surface">
            @foreach ($members as $member)
                <li>
                    {{-- A member is a door only for someone who may change them; otherwise the row just reads. --}}
                    @php
                        $editable = in_array($member->id, $editableIds, true);
                    @endphp
                    <{{ $editable ? 'a' : 'div' }} @if ($editable) href="{{ route('settings.members.edit', $member) }}" @endif @class(['flex flex-col gap-2 p-4 md:flex-row md:items-center md:justify-between', 'hover:bg-slate-50' => $editable])>
                        <div class="min-w-0">
                            <p class="truncate font-medium text-slate-900">
                                {{ $member->user->name }}
                                @if ($member->user_id === auth()->id())<span class="text-sm font-normal text-slate-500">({{ __('members.you') }})</span>@endif
                            </p>
                            <p class="truncate text-sm text-slate-500">{{ $member->user->email }}</p>
                        </div>
                        <div class="flex flex-wrap items-center gap-2 md:justify-end">
                            @forelse ($roleNames[$member->user_id] ?? [] as $roleName)
                                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ $roleName }}</span>
                            @empty
                                <span class="text-xs text-slate-400">{{ __('members.no_roles') }}</span>
                            @endforelse
                            <span @class([
                                'rounded-full px-2 py-0.5 text-xs font-medium',
                                'bg-emerald-50 text-emerald-700' => $member->status->value === 'active',
                                'bg-amber-50 text-amber-800' => $member->status->value === 'suspended',
                            ])>{{ __('members.status.'.$member->status->value) }}</span>
                        </div>
                    </{{ $editable ? 'a' : 'div' }}>
                </li>
            @endforeach
        </ul>
        {{ $members->links() }}
    @endif
</x-layouts.app>
