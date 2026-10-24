{{-- Cursor pages: a list is walked forwards and back from where you are, so there is no page count to
     show — only how many records this page holds and the two ways out of it. It is shown even when the
     list fits on one page, with both ways out resting, so a list always says where it ends. --}}
@if ($paginator->isNotEmpty())
    {{-- Inside a card ($inline) it is a footer row; under a list it is its own surface. --}}
    <nav role="navigation" aria-label="{{ __('pagination.navigation') }}" @class(['flex items-center justify-between gap-3', 'mt-3 border-t border-slate-100 pt-3' => $inline ?? false, 'surface px-4 py-3 sm:px-5' => ! ($inline ?? false)]) data-cursor-pagination>
        <p class="text-sm text-slate-500">{{ trans_choice('pagination.on_page', $paginator->count(), ['count' => $paginator->count()]) }}</p>

        @php
            $link = 'inline-flex min-h-10 items-center gap-1.5 rounded-lg border px-3.5 text-sm font-semibold transition-colors';
            $on = 'border-slate-200 bg-white text-slate-700 shadow-sm shadow-slate-900/[0.04] hover:border-slate-300 hover:bg-slate-50 hover:text-slate-900';
            $off = 'cursor-not-allowed border-slate-100 bg-slate-50 text-slate-400';
        @endphp
        <div class="flex items-center gap-2">
            @if ($paginator->onFirstPage())
                <span class="{{ $link }} {{ $off }}" aria-disabled="true">{!! __('pagination.previous') !!}</span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" class="{{ $link }} {{ $on }}">{!! __('pagination.previous') !!}</a>
            @endif

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" class="{{ $link }} {{ $on }}">{!! __('pagination.next') !!}</a>
            @else
                <span class="{{ $link }} {{ $off }}" aria-disabled="true">{!! __('pagination.next') !!}</span>
            @endif
        </div>
    </nav>
@endif
