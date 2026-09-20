{{-- Where you are in an operation, and everything else about it one click away. --}}
<div class="w-full min-w-0 space-y-3" data-operation-nav="{{ $current ?? '' }}">
    @if ($breadcrumb)
        <nav class="flex flex-wrap items-center gap-x-2 gap-y-1 text-sm text-slate-500" aria-label="{{ __('operations.breadcrumb') }}">
            <a href="{{ route('operations.index') }}" class="hover:text-slate-800 hover:underline">{{ __('operations.title') }}</a>
            <span aria-hidden="true" class="text-slate-300">/</span>
            <a href="{{ route('operations.show', $operation) }}" class="font-medium text-slate-800 hover:underline">{{ $operation->reference }}</a>
            @if ($operation->vessel)
                <span class="text-slate-300" aria-hidden="true">·</span>
                <a href="{{ route('vessels.show', $operation->vessel) }}" class="hover:text-slate-800 hover:underline">{{ $operation->vessel->name }}</a>
            @endif
        </nav>
    @endif

    {{-- Tabs, not chips: a rule under the page you are on reads as navigation and stays out of the way.
         It scrolls sideways on a phone, so nothing is ever hidden off the edge. --}}
    <div class="-mx-4 overflow-x-auto border-b border-slate-200 px-4 sm:-mx-6 sm:px-6 lg:-mx-8 lg:overflow-visible lg:px-8">
        <ul class="flex min-w-max gap-x-6 lg:min-w-0 lg:flex-wrap">
            @foreach ($sections as $section)
                @php($on = $section->key === $current)
                <li>
                    <a href="{{ $section->url }}" data-nav-section="{{ $section->key }}"
                       @if ($on) aria-current="page" @endif
                       class="tab {{ $on ? 'tab-on' : 'tab-off' }}">
                        {{ $section->label }}
                        @if ($section->count !== null)
                            <span @class([
                                'tab-count',
                                'bg-brand-600 text-white' => $on,
                                'bg-amber-100 text-amber-900' => ! $on && $section->attention,
                                'bg-slate-100 text-slate-600' => ! $on && ! $section->attention,
                            ])>{{ $section->count }}</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ul>
    </div>
</div>
