<x-layouts.app :title="$counterparty->name">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="flex flex-wrap gap-1">
            @foreach ($counterparty->types() as $type)
                <span class="rounded-full bg-slate-100 px-2 py-0.5 text-xs text-slate-700">{{ $type->label() }}</span>
            @endforeach
            @if ($counterparty->isArchived())
                <span class="rounded-full bg-amber-50 px-2 py-0.5 text-xs text-amber-800">{{ __('counterparties.archived') }}</span>
            @endif
        </div>
        @can('update', $counterparty)
            <div class="flex flex-col gap-2 sm:flex-row">
                <x-button variant="secondary" :href="route('counterparties.edit', $counterparty)">{{ __('counterparties.edit') }}</x-button>
                <form method="POST" action="{{ $counterparty->isArchived() ? route('counterparties.restore', $counterparty) : route('counterparties.archive', $counterparty) }}">
                    @csrf
                    <x-button variant="secondary" class="w-full" :title="__('counterparties.archive_help')">{{ $counterparty->isArchived() ? __('counterparties.restore') : __('counterparties.archive') }}</x-button>
                </form>
            </div>
        @endcan
    </div>

    <x-card>
        <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
            @foreach ([
                'legal_name' => $counterparty->legal_name,
                'country_code' => $countryName,
                'tax_number' => $counterparty->tax_number,
                'registration_number' => $counterparty->registration_number,
                'email' => $counterparty->email,
                'phone' => $counterparty->phone,
                'website' => $counterparty->website,
                'address' => $counterparty->address,
                'notes' => $counterparty->notes,
            ] as $field => $value)
                @if ($value)
                    <div class="min-w-0">
                        <dt class="text-slate-500">{{ __('counterparties.fields.'.$field) }}</dt>
                        <dd class="whitespace-pre-line break-words font-medium text-slate-800">{{ $value }}</dd>
                    </div>
                @endif
            @endforeach
        </dl>
    </x-card>

    <x-card :title="__('counterparties.contacts.title')" :description="__('counterparties.contacts.personal_data_notice')">
        @if ($counterparty->contacts->isEmpty())
            <p class="text-sm text-slate-500">{{ __('counterparties.contacts.empty') }}</p>
        @else
            <ul class="divide-y divide-slate-100">
                @foreach ($counterparty->contacts as $contact)
                    <li class="py-3" x-data="{ editing: false }">
                        <div class="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                            <div class="min-w-0 text-sm">
                                <p class="font-medium {{ $contact->isAnonymized() ? 'italic text-slate-400' : 'text-slate-900' }}">
                                    {{ $contact->displayName() }}
                                    @if ($contact->is_primary)<span class="ml-1 rounded-full bg-brand-50 px-2 py-0.5 text-xs text-brand-700">{{ __('counterparties.contacts.primary') }}</span>@endif
                                </p>
                                @unless ($contact->isAnonymized())
                                    <p class="text-slate-500">{{ collect([$contact->position, $contact->email, $contact->phone])->filter()->implode(' · ') }}</p>
                                @endunless
                            </div>
                            @can('update', $counterparty)
                                @unless ($contact->isAnonymized())
                                    <div class="flex gap-2">
                                        <x-button type="button" variant="secondary" @click="editing = !editing">{{ __('counterparties.contacts.edit') }}</x-button>
                                        <form method="POST" action="{{ route('counterparties.contacts.anonymize', [$counterparty, $contact]) }}" onsubmit="return confirm(@js(__('counterparties.contacts.anonymize_confirm')))">
                                            @csrf
                                            <x-button variant="danger">{{ __('counterparties.contacts.anonymize') }}</x-button>
                                        </form>
                                    </div>
                                @endunless
                            @endcan
                        </div>
                        @can('update', $counterparty)
                            @unless ($contact->isAnonymized())
                                <form x-cloak x-show="editing" method="POST" action="{{ route('counterparties.contacts.update', [$counterparty, $contact]) }}" class="mt-3">
                                    @csrf
                                    @method('PUT')
                                    @include('counterparties.partials.contact-fields', ['contact' => $contact, 'prefix' => 'contact-'.$contact->ulid])
                                </form>
                            @endunless
                        @endcan
                    </li>
                @endforeach
            </ul>
        @endif

        @can('update', $counterparty)
            <div x-data="{ open: @js($errors->any()) }" class="mt-4 border-t border-slate-100 pt-4">
                <x-button type="button" variant="secondary" @click="open = !open">{{ __('counterparties.contacts.add') }}</x-button>
                <form x-cloak x-show="open" method="POST" action="{{ route('counterparties.contacts.store', $counterparty) }}" class="mt-3">
                    @csrf
                    @include('counterparties.partials.contact-fields', ['contact' => null, 'prefix' => 'new-contact'])
                </form>
            </div>
        @endcan
    </x-card>

    @include('integrations.screening', ['subject' => $counterparty, 'screenRoute' => route('counterparties.screen', $counterparty)])
</x-layouts.app>
