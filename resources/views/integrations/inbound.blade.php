<x-layouts.app :title="__('integrations.inbound.title')">
    <div>
        <h2 class="text-lg font-semibold text-slate-900">{{ __('integrations.inbound.title') }}</h2>
        <p class="mt-1 text-sm text-slate-600">{{ __('integrations.inbound.help') }}</p>
    </div>

    <x-card :title="__('integrations.inbound.address_title')">
        @if ($inboundAddress)
            <p class="font-mono text-sm text-slate-900" data-inbound-address>{{ $inboundAddress }}</p>
            <p class="mt-1 text-xs text-slate-500">{{ __('integrations.inbound.address_help') }}</p>
        @else
            <p class="text-sm text-slate-600" data-inbound-off>{{ __('integrations.inbound.off') }}</p>
        @endif
    </x-card>

    <nav class="flex rounded-lg border border-slate-200 bg-white p-1 text-sm sm:w-fit" aria-label="{{ __('integrations.inbound.title') }}">
        @foreach (App\Domain\Integrations\Enums\InboundStatus::cases() as $tab)
            <a href="{{ route('inbound-mail.index', ['status' => $tab->value]) }}" @class([
                'flex min-h-11 flex-1 items-center justify-center rounded-md px-4',
                'bg-brand-600 font-semibold text-white' => $status === $tab,
                'text-slate-600 hover:bg-slate-100' => $status !== $tab,
            ]) @if ($status === $tab) aria-current="page" @endif>{{ $tab->label() }}</a>
        @endforeach
    </nav>

    @if ($messages->isEmpty())
        <x-card><p class="text-sm text-slate-500" data-empty>{{ __('integrations.inbound.empty') }}</p></x-card>
    @else
        <div class="space-y-4">
            @foreach ($messages as $message)
                <x-card>
                    <div class="flex flex-wrap items-baseline justify-between gap-2" data-message="{{ $message->status->value }}">
                        <div class="min-w-0">
                            <p class="font-medium text-slate-900">{{ $message->subject ?? __('integrations.inbound.no_subject') }}</p>
                            <p class="text-sm text-slate-600">{{ $message->from_name ? $message->from_name.' · ' : '' }}{{ $message->from_address }} · <x-datetime :value="$message->received_at" /></p>
                        </div>
                        <div class="text-sm text-slate-600">
                            @if ($message->operation)
                                <a href="{{ route('operations.show', $message->operation) }}" class="font-medium text-brand-600 hover:underline" data-matched>{{ $message->operation->reference }}</a>
                            @elseif ($message->matched_reference)
                                <span class="text-amber-800" data-ambiguous>{{ __('integrations.inbound.ambiguous', ['references' => $message->matched_reference]) }}</span>
                            @else
                                <span data-unmatched>{{ __('integrations.inbound.unmatched') }}</span>
                            @endif
                        </div>
                    </div>

                    <ul class="mt-3 divide-y divide-slate-100 text-sm">
                        @foreach ($message->attachments as $attachment)
                            <li class="flex flex-wrap items-baseline justify-between gap-2 py-2" data-attachment="{{ $attachment->status->value }}">
                                <span class="min-w-0 truncate">{{ $attachment->filename }} <span class="text-xs text-slate-500">{{ $attachment->mime_type }} · {{ number_format($attachment->size_bytes / 1024, 0) }} KB</span></span>
                                <span class="text-slate-600">
                                    @if ($attachment->document)
                                        <a href="{{ route('documents.download', $attachment->document) }}" class="text-brand-600 hover:underline">{{ $attachment->status->label() }}</a>
                                    @else
                                        {{ $attachment->status->label() }}@if ($attachment->rejected_reason) · <span class="text-red-700">{{ __($attachment->rejected_reason) }}</span>@endif
                                    @endif
                                </span>
                            </li>
                        @endforeach
                        @if ($message->attachments->isEmpty())
                            <li class="py-2 text-slate-500" data-no-attachments>{{ __('integrations.inbound.no_attachments') }}</li>
                        @endif
                    </ul>

                    @if ($message->status->isOpen() && $message->attachments->isNotEmpty())
                        @can('file', $message)
                            <div class="mt-3 grid gap-3 lg:grid-cols-[2fr_1fr_auto]">
                                <form method="POST" action="{{ route('inbound-mail.file', $message) }}" class="contents">
                                    @csrf
                                    <x-select name="operation" :label="__('integrations.inbound.file_against')" :options="$operations" :selected="$message->operation?->ulid" />
                                    <x-select name="document_type" :label="__('documents.fields.type')" :options="$types" selected="other" />
                                    <div class="flex items-end"><x-button data-file>{{ __('integrations.inbound.file') }}</x-button></div>
                                </form>
                            </div>
                            <form method="POST" action="{{ route('inbound-mail.discard', $message) }}" class="mt-2 flex flex-col gap-2 sm:flex-row sm:items-end">
                                @csrf
                                <div class="flex-1"><x-input name="note" :label="__('integrations.inbound.discard_note')" optional /></div>
                                <x-button variant="secondary" data-discard>{{ __('integrations.inbound.discard') }}</x-button>
                            </form>
                        @endcan
                    @elseif ($message->handledBy)
                        <p class="mt-3 text-xs text-slate-500" data-handled>
                            {{ __('integrations.inbound.handled_by', ['who' => $message->handledBy->name]) }}@if ($message->note) · {{ $message->note }}@endif
                        </p>
                    @endif
                </x-card>
            @endforeach
        </div>

        {{ $messages->links() }}
    @endif
</x-layouts.app>
