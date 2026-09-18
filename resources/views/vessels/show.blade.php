@inject('quantities', 'App\Domain\Measurement\Services\QuantityFormatter')
<x-layouts.app :title="$vessel->name">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
        <p class="text-sm text-slate-600">{{ $vessel->vessel_type->label() }} @if ($vessel->imo_number) · IMO {{ $vessel->imo_number }} @endif</p>
        @can('update', $vessel)
            <div class="flex flex-col gap-2 sm:flex-row">
                @if ($providerAvailable && $vessel->imo_number)
                    <form method="POST" action="{{ route('vessels.fetch-particulars', $vessel) }}" title="{{ __('vessels.fetch_help') }}">
                        @csrf
                        <x-button variant="secondary" class="w-full">{{ __('vessels.fetch') }}</x-button>
                    </form>
                @endif
                <x-button variant="secondary" :href="route('vessels.edit', $vessel)">{{ __('vessels.edit') }}</x-button>
            </div>
        @endcan
    </div>

    <x-card>
        <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
            @foreach ([
                'flag_country_code' => $flagName,
                'mmsi' => $vessel->mmsi,
                'call_sign' => $vessel->call_sign,
                'year_built' => $vessel->year_built,
                'deadweight' => $vessel->deadweight() ? $quantities->format($vessel->deadweight(), scale: 3) : null,
                'gross_tonnage' => $vessel->gross_tonnage,
                'notes' => $vessel->notes,
            ] as $field => $value)
                @if ($value !== null && $value !== '')
                    <div class="min-w-0">
                        <dt class="text-slate-500">{{ __('vessels.fields.'.$field) }}</dt>
                        <dd class="whitespace-pre-line break-words font-medium text-slate-800">{{ $value }}</dd>
                    </div>
                @endif
            @endforeach
        </dl>
        @if ($vessel->particulars_source)
            <p class="mt-4 text-xs text-slate-500">{{ __('vessels.source', ['source' => $vessel->particulars_source, 'time' => app(App\Domain\Time\Services\DisplayTime::class)->format($vessel->particulars_fetched_at ?? now())]) }}</p>
        @endif
    </x-card>

    @if ($record)
        @include('vessels.record', ['record' => $record])
    @endif

    @include('integrations.position', ['vessel' => $vessel])

    @include('integrations.screening', ['subject' => $vessel, 'screenRoute' => route('vessels.screen', $vessel)])
</x-layouts.app>
