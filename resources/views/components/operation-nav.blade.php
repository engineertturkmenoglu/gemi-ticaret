@php
    // Each section's own screen, so a tab can say what it holds before it is opened.
    $sectionRoutes = [
        'overview' => 'operations.show',
        'sof' => 'operations.sof.index',
        'trips' => 'operations.trips.index',
        'quantities' => 'operations.quantities.index',
        'exceptions' => 'operations.anomalies.index',
        'reconciliation' => 'operations.reconciliation.show',
        'laytime' => 'operations.laytime.show',
        'cases' => 'cases.index',
        'costs' => 'operations.costs.index',
        'invoices' => 'invoices.index',
        'pnl' => 'operations.pnl',
        'explanation' => 'operations.explanation',
    ];
    $sectionHint = function (string $key) use ($sectionRoutes): ?string {
        $hint = isset($sectionRoutes[$key]) ? 'guide.'.$sectionRoutes[$key].'.summary' : null;

        return $hint !== null && \Illuminate\Support\Facades\Lang::has($hint) ? __($hint) : null;
    };
@endphp

{{-- Where you are in an operation, and everything else about it one click away. --}}
<div class="w-full min-w-0 space-y-3" data-operation-nav="{{ $current ?? '' }}">
    @if ($breadcrumb)
        <nav class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-slate-500" aria-label="{{ __('operations.breadcrumb') }}">
            <a href="{{ route('operations.index') }}" class="hover:text-slate-800 hover:underline">{{ __('operations.title') }}</a>
            <svg class="h-4 w-4 text-slate-300" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.22 5.22a.75.75 0 0 1 1.06 0l4.25 4.25a.75.75 0 0 1 0 1.06l-4.25 4.25a.75.75 0 0 1-1.06-1.06L11.94 10 8.22 6.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>
            <a href="{{ route('operations.show', $operation) }}" class="font-semibold text-slate-800 hover:underline">{{ $operation->reference }}</a>
            @if ($operation->vessel)
                <span class="text-slate-300" aria-hidden="true">·</span>
                @can('view', $operation->vessel)
                    <a href="{{ route('vessels.show', $operation->vessel) }}" class="hover:text-slate-800 hover:underline">{{ $operation->vessel->name }}</a>
                @else
                    <span>{{ $operation->vessel->name }}</span>
                @endcan
            @endif
        </nav>
    @endif

    {{-- One segmented bar, the page you are on raised on white. On a phone it scrolls sideways; on a
         desk every section stays in view, wrapping inside the bar rather than off its edge. --}}
    <div class="-mx-4 overflow-x-auto px-4 pb-1 sm:mx-0 sm:px-0 lg:overflow-visible [scrollbar-width:thin]">
        <ul class="flex w-max min-w-full gap-1 rounded-xl bg-slate-200/60 p-1 lg:w-full lg:flex-wrap">
            @foreach ($sections as $section)
                @php
                    $on = $section->key === $current;
                @endphp
                <li>
                    <a href="{{ $section->url }}" data-nav-section="{{ $section->key }}"
                       @if ($hint = $sectionHint($section->key)) title="{{ $hint }}" @endif
                       @if ($on) aria-current="page" @endif
                       class="tab {{ $on ? 'tab-on' : 'tab-off' }}">
                        {{ $section->label }}
                        @if ($section->count !== null)
                            <span @class([
                                'tab-count',
                                'bg-brand-600 text-white' => $on,
                                'bg-amber-100 text-amber-800' => ! $on && $section->attention,
                                'bg-white text-slate-600 ring-1 ring-slate-200' => ! $on && ! $section->attention,
                            ])>{{ $section->count }}</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    </div>

    <x-screen-guide />
</div>
