{{-- Vessel position panel: $vessel, $position (latest or null), $providerConfigured --}}
<x-card :title="__('integrations.position.title')" :description="__('integrations.position.help')">
    @error('position')<div role="alert" class="mb-3 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" data-position-error>{{ $message }}</div>@enderror

    @if (! $position)
        <p class="text-sm text-slate-600" data-no-position>{{ __('integrations.position.never') }}</p>
    @else
        <div class="flex flex-wrap items-baseline gap-2 text-sm" data-position="{{ $position->provider }}">
            <span @class([
                'rounded-full px-2 py-0.5 font-medium',
                'bg-amber-100 text-amber-900' => $position->isStale(),
                'bg-slate-100 text-slate-700' => ! $position->isStale(),
            ]) data-position-age>{{ __('integrations.position.age', ['age' => $position->ageMinutes()]) }}@if ($position->isStale()) · {{ __('integrations.position.stale') }}@endif</span>
            <span class="text-slate-600">{{ __('integrations.position.reported', ['provider' => $position->provider]) }} · <x-datetime :value="$position->reported_at" /></span>
        </div>

        <dl class="mt-3 grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div><dt class="text-xs text-slate-500">{{ __('integrations.position.coordinates') }}</dt><dd class="mt-0.5 tabular-nums" data-coordinates>{{ $position->coordinates() }}</dd></div>
            @if ($position->speed_knots !== null)
                <div><dt class="text-xs text-slate-500">{{ __('integrations.position.speed') }}</dt><dd class="mt-0.5 tabular-nums">{{ __('integrations.position.knots', ['value' => number_format($position->speed_knots, 1)]) }}</dd></div>
            @endif
            @if ($position->course_degrees !== null)
                <div><dt class="text-xs text-slate-500">{{ __('integrations.position.course') }}</dt><dd class="mt-0.5 tabular-nums">{{ __('integrations.position.degrees', ['value' => number_format($position->course_degrees, 0)]) }}</dd></div>
            @endif
            @if ($position->destination)
                <div><dt class="text-xs text-slate-500">{{ __('integrations.position.destination') }}</dt><dd class="mt-0.5">{{ $position->destination }}</dd></div>
            @endif
            @if ($position->eta)
                <div><dt class="text-xs text-slate-500">{{ __('integrations.position.eta') }}</dt><dd class="mt-0.5"><x-datetime :value="$position->eta" /></dd></div>
            @endif
            @if ($position->navigational_status)
                <div><dt class="text-xs text-slate-500">{{ __('integrations.position.status') }}</dt><dd class="mt-0.5">{{ $position->navigational_status }}</dd></div>
            @endif
        </dl>

        @if (($track ?? []) !== [])
            <div
                class="mt-4 h-72 w-full overflow-hidden rounded-lg border border-slate-200"
                data-vessel-map
                data-track="{{ json_encode($track) }}"
                data-label="{{ $vessel->name.' · '.$position->coordinates() }}"
                role="img"
                aria-label="{{ __('integrations.position.map_alt', ['vessel' => $vessel->name, 'coordinates' => $position->coordinates()]) }}"
            ></div>
        @endif

        <p class="mt-3 text-xs text-slate-500" data-not-evidence>{{ __('integrations.position.not_evidence') }}</p>
    @endif

    @can('screen', $vessel)
        @if ($providerConfigured)
            <form method="POST" action="{{ route('vessels.position', $vessel) }}" class="mt-3">
                @csrf
                <x-button variant="secondary" data-fetch-position>{{ $position ? __('integrations.position.again') : __('integrations.position.fetch') }}</x-button>
            </form>
        @else
            <p class="mt-3 text-sm text-slate-600" data-provider-off>{{ __('integrations.position.no_provider') }}</p>
        @endif
    @endcan
</x-card>
