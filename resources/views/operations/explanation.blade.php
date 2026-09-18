<x-layouts.app :title="__('ai.explain.title').' · '.$operation->reference">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <div class="min-w-0">
            <a href="{{ route('operations.show', $operation) }}" class="text-sm text-brand-600 hover:underline">← {{ $operation->reference }} · {{ $operation->vessel?->name ?? __('operations.no_vessel') }}</a>
            <p class="mt-1 text-sm text-slate-600">{{ __('ai.explain.subtitle') }}</p>
        </div>
        @if ($enabled)
            <form method="POST" action="{{ route('operations.explanation.store', $operation) }}">
                @csrf
                @if ($interpretation)<input type="hidden" name="refresh" value="1">@endif
                <x-button variant="secondary" data-explain>{{ $interpretation ? __('ai.explain.again') : __('ai.explain.ask') }}</x-button>
            </form>
        @endif
    </div>

    @error('ai')<div role="alert" class="rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" data-ai-error>{{ $message }}</div>@enderror

    @if (! $enabled && ! $interpretation)
        <p class="rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm text-slate-700" data-ai-off>{{ __('ai.explain.disabled') }}</p>
    @endif

    @if ($interpretation)
        <x-card :title="__('ai.explain.reading_title')" :description="__('ai.explain.reading_help', ['model' => $interpretation->interaction?->model ?? '—', 'version' => $interpretation->prompt_version])">
            <div class="prose prose-sm max-w-none whitespace-pre-line text-slate-800" data-explanation>{{ $interpretation->body }}</div>
            <p class="mt-4 text-xs text-slate-500">
                {{ __('ai.explain.cited', ['ids' => implode(', ', $interpretation->citedIds()), 'count' => count($interpretation->citedIds())]) }}
                · <x-datetime :value="$interpretation->created_at" />
            </p>
        </x-card>
    @endif

    <x-card :title="__('ai.explain.facts_title')" :description="__('ai.explain.facts_help')">
        @php($cited = $interpretation ? $interpretation->citedIds() : [])
        <ul class="divide-y divide-slate-100 text-sm">
            @foreach ($pack->facts as $fact)
                <li class="grid gap-1 py-2 sm:grid-cols-[2.5rem_16rem_minmax(0,1fr)] sm:items-baseline sm:gap-3" data-fact="{{ $fact->key }}">
                    <span @class(['font-mono text-xs', 'font-semibold text-brand-700' => in_array($fact->id, $cited, true), 'text-slate-400' => ! in_array($fact->id, $cited, true)])>{{ $fact->id }}</span>
                    <span class="min-w-0 text-slate-600">{{ $fact->label }}</span>
                    <span class="min-w-0 break-words">
                        @if ($fact->isMissing())
                            <span class="text-amber-800" data-fact-missing>{{ __('ai.explain.not_recorded') }}</span>
                        @else
                            <span class="font-medium text-slate-900">{{ $fact->value }}</span>
                        @endif
                        @if ($fact->confidence)<span class="ml-1 rounded bg-slate-100 px-1.5 text-xs text-slate-600">{{ $fact->confidence->label() }}</span>@endif
                        @if ($fact->note)<span class="block text-xs text-slate-500">{{ $fact->note }}</span>@endif
                    </span>
                </li>
            @endforeach
        </ul>
        @if ($pack->missing() !== [])
            <p class="mt-3 text-xs text-amber-800" data-missing-count>{{ __('ai.explain.missing', ['count' => count($pack->missing())]) }}</p>
        @endif
    </x-card>
</x-layouts.app>
