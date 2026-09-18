{{-- Sanctions screening panel: $subject (counterparty or vessel), $screenRoute, $screening (latest or null), $listConfigured --}}
<x-card :title="__('integrations.screening.title')" :description="__('integrations.screening.help')">
    @error('screening')<div role="alert" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" data-screening-error>{{ $message }}</div>@enderror
    @error('reason')<div role="alert" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">{{ $message }}</div>@enderror

    @if (! $screening)
        <p class="text-sm text-slate-600" data-never-screened>{{ __('integrations.screening.never') }}</p>
    @else
        <div class="flex flex-wrap items-baseline gap-2 text-sm" data-screening="{{ $screening->outcome->value }}">
            <span @class([
                'rounded-full px-2 py-0.5 font-medium',
                'bg-emerald-100 text-emerald-800' => $screening->outcome === App\Domain\Integrations\Enums\ScreeningOutcome::Clear,
                'bg-red-100 text-red-800' => $screening->outcome === App\Domain\Integrations\Enums\ScreeningOutcome::Hit,
                'bg-amber-100 text-amber-900' => $screening->outcome === App\Domain\Integrations\Enums\ScreeningOutcome::Cleared,
            ])>{{ $screening->outcome->label() }}</span>
            <span class="text-slate-600">{{ __('integrations.screening.when', ['provider' => $screening->provider, 'version' => $screening->list_version]) }} · <x-datetime :value="$screening->screened_at" /></span>
        </div>

        @if ($screening->matches() !== [])
            <ul class="mt-3 divide-y divide-slate-100 text-sm">
                @foreach ($screening->matches() as $match)
                    <li class="py-2" data-match>
                        <span class="font-medium text-slate-900">{{ $match->name }}</span>
                        <span class="text-slate-600">· {{ $match->list }}@if ($match->programme) · {{ $match->programme }}@endif</span>
                        <span class="block text-xs text-slate-500">{{ __('integrations.screening.reasons.'.$match->reason) }}@if ($match->identifier) · {{ $match->identifier }}@endif</span>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($screening->cleared_reason)
            <p class="mt-3 rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-900" data-cleared>
                {{ __('integrations.screening.cleared_by', ['who' => $screening->clearedBy?->name ?? '—']) }} — {{ $screening->cleared_reason }}
            </p>
        @elseif ($screening->outcome === App\Domain\Integrations\Enums\ScreeningOutcome::Hit)
            @can('clear', $screening)
                <form method="POST" action="{{ route('sanctions-screenings.clear', $screening) }}" class="mt-3 flex flex-col gap-2 sm:flex-row sm:items-end">
                    @csrf
                    <div class="flex-1"><x-input name="reason" :label="__('integrations.screening.clear_reason')" :hint="__('integrations.screening.clear_hint')" /></div>
                    <x-button variant="secondary" data-clear-hit>{{ __('integrations.screening.clear_action') }}</x-button>
                </form>
            @endcan
        @endif
    @endif

    @can('screen', $subject)
        @if ($listConfigured)
            <form method="POST" action="{{ $screenRoute }}" class="mt-3">
                @csrf
                <x-button variant="secondary" data-screen>{{ $screening ? __('integrations.screening.again') : __('integrations.screening.screen') }}</x-button>
            </form>
        @else
            <p class="mt-3 text-sm text-slate-600" data-list-off>{{ __('integrations.screening.no_list') }}</p>
        @endif
    @endcan
</x-card>
