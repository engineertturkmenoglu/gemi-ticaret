<x-layouts.app :title="__('ai.settings_title')">
    <div>
        <h2 class="text-lg font-semibold text-slate-900">{{ __('ai.settings_title') }}</h2>
        <p class="mt-1 text-sm text-slate-600">{{ __('ai.settings_subtitle') }}</p>
    </div>

    @error('ai')<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" data-ai-error>{{ $message }}</div>@enderror

    <x-card :title="__('ai.status_title')">
        <dl class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <dt class="text-xs text-slate-500">{{ __('ai.fields.state') }}</dt>
                <dd class="mt-1">
                    <span @class(['inline-flex items-center rounded-full px-2 py-0.5 text-sm font-medium', 'bg-emerald-100 text-emerald-800' => $enabled, 'bg-slate-100 text-slate-700' => ! $enabled]) data-ai-state="{{ $enabled ? 'on' : 'off' }}">
                        {{ $enabled ? __('ai.state.on') : __('ai.state.off') }}
                    </span>
                </dd>
            </div>
            <div><dt class="text-xs text-slate-500">{{ __('ai.fields.provider') }}</dt><dd class="mt-1 font-medium">{{ $provider->name() }}</dd></div>
            <div><dt class="text-xs text-slate-500">{{ __('ai.fields.model') }}</dt><dd class="mt-1 font-medium">{{ $provider->model() }}</dd></div>
            <div>
                <dt class="text-xs text-slate-500">{{ __('ai.fields.spent') }}</dt>
                <dd class="mt-1 font-medium tabular-nums" data-ai-spent>${{ $spent }}@if ($budget !== null) <span class="text-xs font-normal text-slate-500">/ ${{ $budget }}</span>@endif</dd>
            </div>
        </dl>

        @if (! $enabled)
            <p class="mt-4 rounded-lg bg-slate-50 p-3 text-sm text-slate-700" data-ai-disabled>{{ __('ai.disabled_help') }}</p>
        @endif

        @can('create', App\Models\AiInteraction::class)
            <form method="POST" action="{{ route('settings.ai.test') }}" class="mt-4">
                @csrf
                <x-button variant="secondary" data-ai-test>{{ __('ai.test') }}</x-button>
                <span class="ml-2 text-xs text-slate-500">{{ __('ai.test_help') }}</span>
            </form>
        @endcan
    </x-card>

    <x-card :title="__('ai.usage_title')" :description="__('ai.usage_since', ['date' => $since->toDateString()])">
        @if ($byPurpose === [])
            <p class="text-sm text-slate-500" data-ai-no-usage>{{ __('ai.no_usage') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-2 py-2.5">{{ __('ai.fields.purpose') }}</th>
                            <th class="px-2 py-2.5 text-right">{{ __('ai.fields.calls') }}</th>
                            <th class="px-2 py-2.5 text-right">{{ __('ai.fields.failed') }}</th>
                            <th class="px-2 py-2.5 text-right">{{ __('ai.fields.tokens') }}</th>
                            <th class="px-2 py-2.5 text-right">{{ __('ai.fields.cost') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($byPurpose as $row)
                            <tr data-ai-purpose="{{ $row['purpose']?->value }}">
                                <td class="px-2 py-2.5 font-medium text-slate-800">{{ $row['purpose']?->label() }}</td>
                                <td class="px-2 py-2.5 text-right tabular-nums">{{ $row['calls'] }}</td>
                                <td @class(['px-2 py-1 text-right tabular-nums', 'text-red-700 font-medium' => $row['failed'] > 0])>{{ $row['failed'] }}</td>
                                <td class="px-2 py-2.5 text-right tabular-nums">{{ number_format($row['tokens']) }}</td>
                                <td class="px-2 py-2.5 text-right tabular-nums">${{ $row['cost'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-card>

    <x-card :title="__('ai.log_title')" :description="__('ai.log_help')">
        @if ($interactions->isEmpty())
            <p class="text-sm text-slate-500">{{ __('ai.no_usage') }}</p>
        @else
            <div class="overflow-x-auto">
                <table class="w-full min-w-[34rem] text-left text-sm">
                    <thead class="border-b border-slate-200 text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-2 py-2.5">{{ __('ai.fields.when') }}</th>
                            <th class="px-2 py-2.5">{{ __('ai.fields.purpose') }}</th>
                            <th class="px-2 py-2.5">{{ __('ai.fields.who') }}</th>
                            <th class="px-2 py-2.5">{{ __('ai.fields.model') }}</th>
                            <th class="px-2 py-2.5 text-right">{{ __('ai.fields.tokens') }}</th>
                            <th class="px-2 py-2.5 text-right">{{ __('ai.fields.latency') }}</th>
                            <th class="px-2 py-2.5">{{ __('ai.fields.result') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($interactions as $interaction)
                            <tr data-ai-interaction="{{ $interaction->purpose->value }}">
                                <td class="whitespace-nowrap px-2 py-2.5 text-slate-600"><x-datetime :value="$interaction->created_at" /></td>
                                <td class="px-2 py-2.5">{{ $interaction->purpose->label() }}<br><span class="text-xs text-slate-500">{{ $interaction->prompt_version }}</span></td>
                                <td class="px-2 py-2.5 text-slate-600">{{ $interaction->user?->name ?? '—' }}</td>
                                <td class="px-2 py-2.5 text-slate-600">{{ $interaction->model }}</td>
                                <td class="px-2 py-2.5 text-right tabular-nums">{{ number_format($interaction->tokens()) }}</td>
                                <td class="px-2 py-2.5 text-right tabular-nums">{{ number_format($interaction->latency_ms) }} ms</td>
                                <td class="px-2 py-2.5">
                                    <span @class(['text-sm', 'text-emerald-700' => $interaction->status === App\Domain\Intelligence\Enums\AiStatus::Succeeded, 'text-red-700' => $interaction->status !== App\Domain\Intelligence\Enums\AiStatus::Succeeded])>{{ $interaction->status->label() }}</span>
                                    @if ($interaction->error_key)<br><span class="text-xs text-slate-500">{{ __($interaction->error_key, ['detail' => (string) $interaction->error_detail]) }}</span>@endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            {{ $interactions->links(null, ['inline' => true]) }}
        @endif
    </x-card>
</x-layouts.app>
