@php
    // The guide is keyed by the screen's route name; a screen without one simply shows nothing.
    $route = request()->route()?->getName();
    $key = $route !== null ? 'guide.'.$route : null;
    $guide = $key !== null && \Illuminate\Support\Facades\Lang::has($key.'.summary') ? __($key) : null;
    // A create or edit screen without its own guide gets the one every record form shares.
    if ($guide === null && $route !== null && preg_match('/\.(create|edit)$/', $route) === 1) {
        $guide = __('guide.form');
    }
    if (is_array($guide)) {
        request()->attributes->set('screen_guide_rendered', true);
    }
@endphp

@if (is_array($guide))
    {{-- What this screen shows, where its figures come from and what can be done here. The summary is
         always visible; the three details open on demand and the choice is remembered per browser. --}}
    <aside data-page-guide
           x-data="{ open: (() => { try { return localStorage.getItem('cf.guide.open') === '1' } catch (e) { return false } })() }"
           x-init="$watch('open', v => { try { localStorage.setItem('cf.guide.open', v ? '1' : '0') } catch (e) {} })"
           {{ $attributes->class('rounded-2xl border border-brand-100 bg-gradient-to-r from-brand-50 to-white px-4 py-3.5 sm:px-5') }}>
        <div class="flex items-start gap-3">
            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-600/10 text-brand-700" aria-hidden="true">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-7-4a1 1 0 1 1-2 0 1 1 0 0 1 2 0ZM9 9a.75.75 0 0 0 0 1.5h.253a.25.25 0 0 1 .244.304l-.459 2.066A1.75 1.75 0 0 0 10.747 15H11a.75.75 0 0 0 0-1.5h-.253a.25.25 0 0 1-.244-.304l.459-2.066A1.75 1.75 0 0 0 9.253 9H9Z" clip-rule="evenodd"/></svg>
            </span>
            <div class="min-w-0 flex-1">
                <div class="flex items-start justify-between gap-4">
                    <p class="min-w-0 flex-1 text-sm leading-relaxed text-slate-700"><span class="font-semibold text-brand-800">{{ __('guide.title') }}<span :class="open ? '' : 'max-sm:hidden'">:</span></span> <span :class="open ? '' : 'max-sm:hidden'">{{ $guide['summary'] }}</span></p>
                    <button type="button" class="shrink-0 whitespace-nowrap rounded-md px-2 py-0.5 text-sm font-medium text-brand-700 hover:bg-brand-100/60 hover:text-brand-900" @click="open = !open" :aria-expanded="open.toString()">
                        <span x-text="open ? @js(__('guide.less')) : @js(__('guide.more'))">{{ __('guide.more') }}</span>
                    </button>
                </div>
                <dl x-cloak x-show="open" x-transition.opacity class="mt-3 grid gap-3 border-t border-brand-100 pt-3 md:grid-cols-3 md:gap-5">
                    @foreach (['shows', 'source', 'actions'] as $part)
                        @if (! empty($guide[$part]))
                            <div>
                                <dt class="text-xs font-semibold uppercase tracking-wide text-brand-700">{{ __('guide.'.$part) }}</dt>
                                <dd class="mt-1 text-sm leading-relaxed text-slate-600">{{ $guide[$part] }}</dd>
                            </div>
                        @endif
                    @endforeach
                </dl>
            </div>
        </div>
    </aside>
@endif
