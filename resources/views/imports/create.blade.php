<x-layouts.app :title="__('imports.title').' · '.$operation->reference">
    <a href="{{ route('operations.trips.index', $operation) }}" class="text-sm text-brand-600 hover:underline">← {{ __('trips.open_trips') }} · {{ $operation->reference }}</a>

    <x-card :title="__('imports.title')" :description="__('imports.intro', ['port' => $operation->dischargePort->name, 'zone' => $operation->dischargePort->timezone])">
        <form method="POST" action="{{ route('operations.trips.imports.store', $operation) }}" enctype="multipart/form-data" class="space-y-3">
            @csrf
            <x-input name="file" type="file" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" :label="__('imports.file')" :hint="__('imports.file_hint')" required />
            <x-button class="w-full sm:w-auto">{{ __('imports.upload') }}</x-button>
        </form>
    </x-card>

    <x-card :title="__('imports.recent')">
        @if ($batches->isEmpty())
            <p class="text-sm text-slate-500">{{ __('imports.none') }}</p>
        @else
            <ul class="divide-y divide-slate-100">
                @foreach ($batches as $batch)
                    <li class="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
                        <a href="{{ route('trip-imports.show', $batch) }}" class="font-medium text-brand-700 hover:underline">#{{ $batch->id }} · {{ __('imports.uploaded_by', ['name' => $batch->createdBy?->name ?? '—', 'time' => app(App\Domain\Time\Services\DisplayTime::class)->format($batch->created_at ?? now())]) }}</a>
                        <span class="text-slate-600">{{ $batch->status->label() }} · {{ __('imports.counts.total') }} {{ $batch->total_rows }} · {{ __('imports.counts.imported') }} {{ $batch->imported_rows }}</span>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
</x-layouts.app>
