<x-layouts.app :title="__('integrations.erp.title')">
    <div>
        <h2 class="text-lg font-semibold text-slate-900">{{ __('integrations.erp.title') }}</h2>
        <p class="mt-1 text-sm text-slate-600">{{ __('integrations.erp.help') }}</p>
    </div>

    @foreach (['kind', 'from', 'to', 'delivery'] as $key)
        @error($key)<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" data-erp-error>{{ $message }}</div>@enderror
    @endforeach

    @can('create', App\Models\ErpExport::class)
        <x-card :title="__('integrations.erp.prepare_title')" :description="__('integrations.erp.prepare_help')">
            @unless ($signingConfigured)
                <p class="mb-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" data-unsigned>{{ __('integrations.erp.unsigned') }}</p>
            @endunless
            <form method="POST" action="{{ route('erp-exports.store') }}" class="grid gap-3 sm:grid-cols-[1fr_1fr_1fr_auto]">
                @csrf
                <x-select name="kind" :label="__('integrations.erp.kind')" :options="$kinds" />
                <x-input type="date" name="from" :label="__('integrations.erp.from')" :max="$today" />
                <x-input type="date" name="to" :label="__('integrations.erp.to')" :value="$today" :max="$today" />
                <div class="flex items-end"><x-button data-prepare>{{ __('integrations.erp.prepare') }}</x-button></div>
            </form>
        </x-card>
    @endcan

    <x-card :title="__('integrations.erp.history_title')" :description="$endpointConfigured ? __('integrations.erp.endpoint_on') : __('integrations.erp.endpoint_off')">
        @if ($exports->isEmpty())
            <p class="text-sm text-slate-500" data-empty>{{ __('integrations.erp.empty') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-2 py-2.5">{{ __('integrations.erp.kind') }}</th>
                            <th class="px-2 py-2.5">{{ __('integrations.erp.period') }}</th>
                            <th class="px-2 py-2.5 text-right">{{ __('integrations.erp.items') }}</th>
                            <th class="px-2 py-2.5">{{ __('integrations.erp.checksum') }}</th>
                            <th class="px-2 py-2.5">{{ __('integrations.erp.state') }}</th>
                            <th class="px-2 py-2.5"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($exports as $export)
                            <tr data-export="{{ $export->status->value }}">
                                <td class="px-2 py-2.5 font-medium text-slate-800">{{ $export->kind->label() }}</td>
                                <td class="whitespace-nowrap px-2 py-1 text-slate-600">{{ $export->period_from->toDateString() }} – {{ $export->period_to->toDateString() }}</td>
                                <td class="px-2 py-2.5 text-right tabular-nums">{{ $export->item_count }}</td>
                                <td class="px-2 py-2.5 font-mono text-xs text-slate-600" data-checksum>{{ $export->shortChecksum() }}</td>
                                <td class="px-2 py-2.5">
                                    <span @class([
                                        'text-sm',
                                        'text-emerald-700' => $export->status === App\Domain\Integrations\Enums\ErpExportStatus::Delivered,
                                        'text-red-700' => $export->status === App\Domain\Integrations\Enums\ErpExportStatus::Failed,
                                        'text-slate-600' => $export->status === App\Domain\Integrations\Enums\ErpExportStatus::Prepared,
                                    ])>{{ $export->status->label() }}</span>
                                    @if ($export->delivered_at)<span class="block text-xs text-slate-500"><x-datetime :value="$export->delivered_at" /></span>@endif
                                    @if ($export->error_detail)<span class="block text-xs text-red-700">{{ $export->error_detail }}</span>@endif
                                </td>
                                <td class="whitespace-nowrap px-2 py-1 text-right">
                                    <a href="{{ route('erp-exports.download', $export) }}" class="inline-flex min-h-11 items-center text-brand-600 hover:underline" data-download>{{ __('integrations.erp.download') }}</a>
                                    @can('create', App\Models\ErpExport::class)
                                        @if ($endpointConfigured)
                                            <form method="POST" action="{{ route('erp-exports.deliver', $export) }}" class="mt-1 inline">
                                                @csrf
                                                <x-button variant="secondary" data-deliver>{{ $export->delivery_attempts > 0 ? __('integrations.erp.send_again') : __('integrations.erp.send') }}</x-button>
                                            </form>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{ $exports->links(null, ['inline' => true]) }}
        @endif
    </x-card>
</x-layouts.app>
