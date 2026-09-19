{{-- Where you are in an operation, and everything else about it one click away. --}}
<div class="w-full min-w-0 space-y-2" data-operation-nav="{{ $current ?? '' }}">
    @if ($breadcrumb)
        <nav class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-slate-500" aria-label="{{ __('operations.breadcrumb') }}">
            <a href="{{ route('operations.index') }}" class="hover:text-slate-800 hover:underline">{{ __('operations.title') }}</a>
            <span aria-hidden="true" class="text-slate-300">/</span>
            <a href="{{ route('operations.show', $operation) }}" class="font-medium text-slate-800 hover:underline">{{ $operation->reference }}</a>
            @if ($operation->vessel)
                <span class="text-slate-400" aria-hidden="true">·</span>
                <a href="{{ route('vessels.show', $operation->vessel) }}" class="hover:text-slate-800 hover:underline">{{ $operation->vessel->name }}</a>
            @endif
        </nav>
    @endif

    {{-- Scrolls sideways on a phone, wraps on a desk: nothing is ever hidden off the edge. --}}
    <div class="-mx-1 overflow-x-auto pb-1 lg:overflow-visible">
        <ul class="flex min-w-max gap-1.5 px-1 lg:min-w-0 lg:flex-wrap">
            @foreach ($sections as $section)
                <li>
                    <a href="{{ $section->url }}" data-nav-section="{{ $section->key }}"
                       @if ($section->key === $current) aria-current="page" @endif
                       @class([
                           'inline-flex min-h-11 items-center gap-2 rounded-lg border px-3 text-sm font-medium transition-colors',
                           'border-slate-900 bg-slate-900 text-white' => $section->key === $current,
                           'border-slate-200 bg-white text-slate-700 hover:border-slate-300 hover:text-slate-900' => $section->key !== $current,
                       ])>
                        {{ $section->label }}
                        @if ($section->count !== null)
                            <span @class([
                                'rounded-full px-1.5 text-xs font-semibold tabular-nums',
                                'bg-white/15 text-white' => $section->key === $current,
                                'bg-amber-100 text-amber-900' => $section->key !== $current && $section->attention,
                                'bg-slate-100 text-slate-600' => $section->key !== $current && ! $section->attention,
                            ])>{{ $section->count }}</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</div>
