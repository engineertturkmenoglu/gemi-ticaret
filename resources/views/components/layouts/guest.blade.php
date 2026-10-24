@inject('supportedLocales', 'App\Domain\Localization\Services\SupportedLocales')
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $supportedLocales->direction(app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0a1730">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ __('ui.app_name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh bg-white" data-public-motion>
    <div class="lg:grid lg:min-h-dvh lg:grid-cols-[minmax(0,1.05fr)_minmax(0,1fr)]">
        {{-- The brand side: what CargoFlow is for, said once, with the sea moving behind it. --}}
        <aside class="relative hidden overflow-hidden bg-gradient-to-br from-navy-950 via-navy-900 to-brand-700 text-white lg:flex lg:flex-col lg:justify-between lg:px-12 lg:py-10 xl:px-16">
            <div class="cf-float pointer-events-none absolute -right-32 -top-32 h-[28rem] w-[28rem] rounded-full bg-brass-500/25 blur-3xl" aria-hidden="true"></div>
            <div class="cf-drift pointer-events-none absolute -bottom-40 -left-24 h-[30rem] w-[30rem] rounded-full bg-brand-500/30 blur-3xl" aria-hidden="true"></div>
            <div class="cf-shimmer pointer-events-none absolute inset-0 opacity-[0.07] [background-image:radial-gradient(circle_at_1px_1px,white_1px,transparent_0)] [background-size:28px_28px]" aria-hidden="true"></div>
            {{-- Two wave bands, twice as wide as the panel, sliding at different speeds. --}}
            <div class="pointer-events-none absolute inset-x-0 bottom-0 h-40 overflow-hidden" aria-hidden="true">
                <svg class="cf-wave-slow absolute bottom-0 left-0 h-40 w-[200%] text-white/[0.05]" viewBox="0 0 2400 160" preserveAspectRatio="none"><path fill="currentColor" d="M0 80 Q150 30 300 80 T600 80 T900 80 T1200 80 T1500 80 T1800 80 T2100 80 T2400 80 V160 H0Z"/></svg>
                <svg class="cf-wave absolute bottom-0 left-0 h-28 w-[200%] text-white/[0.07]" viewBox="0 0 2400 112" preserveAspectRatio="none"><path fill="currentColor" d="M0 56 Q150 21 300 56 T600 56 T900 56 T1200 56 T1500 56 T1800 56 T2100 56 T2400 56 V112 H0Z"/></svg>
            </div>

            <a href="{{ route('welcome') }}" class="cf-enter relative flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-gradient-to-br from-brand-400 to-brass-500 text-lg font-bold text-white shadow-lg shadow-brand-950/40" aria-hidden="true">C</span>
                <span class="text-lg font-semibold tracking-tight">{{ __('ui.app_name') }}</span>
            </a>

            <div class="relative max-w-xl py-8">
                <h2 class="cf-enter text-[38px] font-semibold leading-tight tracking-tight xl:text-[42px]" style="--cf-delay: 0.1s">{{ __('welcome.panel.headline') }}</h2>
                <p class="cf-enter mt-5 text-base leading-relaxed text-white/75" style="--cf-delay: 0.2s">{{ __('welcome.panel.lede') }}</p>
                <ul class="mt-8 space-y-3.5">
                    @foreach (__('welcome.panel.points') as $point)
                        <li class="cf-enter flex items-center gap-3 text-[15px] text-white/90" style="--cf-delay: {{ 0.3 + $loop->index * 0.1 }}s">
                            <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-400/20 text-emerald-300 ring-1 ring-emerald-300/30" aria-hidden="true">
                                <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd"/></svg>
                            </span>
                            {{ $point }}
                        </li>
                    @endforeach
                </ul>

                {{-- The sample board only where the screen is tall enough to hold it without crowding. --}}
                <div class="cf-enter mt-8 hidden [@media(min-height:940px)]:block" style="--cf-delay: 0.6s">
                    @include('partials.sample-operation', ['id' => 'panel'])
                </div>

                {{-- What you get, one product fact at a time. --}}
                <div class="cf-enter mt-6 flex items-start gap-3 rounded-xl bg-white/[0.06] px-4 py-3 ring-1 ring-white/10" style="--cf-delay: 0.8s">
                    <span class="mt-0.5 shrink-0 text-xs font-semibold uppercase tracking-[0.1em] text-brass-300">{{ __('welcome.panel.facts_label') }}</span>
                    <ul class="min-w-0 flex-1 space-y-1 text-sm leading-relaxed text-white/85" data-rotate="4200" aria-live="polite">
                        @foreach (__('welcome.panel.facts') as $fact)
                            <li>{{ $fact }}</li>
                        @endforeach
                    </ul>
                </div>
            </div>

            <p class="relative flex items-center gap-2 text-xs text-white/55">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd"/></svg>
                {{ __('welcome.panel.secure') }}
            </p>
        </aside>

        {{-- The form side. --}}
        <div class="relative flex min-h-dvh flex-col bg-gradient-to-b from-brand-50/60 via-white to-white lg:min-h-0">
            {{-- On a phone the brand is a band across the top instead of a side. --}}
            <div class="relative overflow-hidden bg-gradient-to-br from-navy-950 via-navy-900 to-brand-700 px-5 pb-8 pt-6 text-white lg:hidden">
                <div class="cf-float pointer-events-none absolute -right-16 -top-16 h-56 w-56 rounded-full bg-brass-500/25 blur-3xl" aria-hidden="true"></div>
                <svg class="cf-wave pointer-events-none absolute bottom-0 left-0 h-10 w-[200%] text-white/[0.07]" viewBox="0 0 2400 80" preserveAspectRatio="none" aria-hidden="true"><path fill="currentColor" d="M0 40 Q150 15 300 40 T600 40 T900 40 T1200 40 T1500 40 T1800 40 T2100 40 T2400 40 V80 H0Z"/></svg>
                <a href="{{ route('welcome') }}" class="relative flex items-center gap-2.5">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-brand-400 to-brass-500 font-bold text-white" aria-hidden="true">C</span>
                    <span class="font-semibold tracking-tight">{{ __('ui.app_name') }}</span>
                </a>
                <p class="relative mt-4 text-xl font-semibold leading-snug">{{ __('welcome.panel.headline') }}</p>
            </div>

            <div class="flex items-center justify-between px-5 pt-5 sm:px-8 lg:pt-8">
                <a href="{{ route('welcome') }}" class="group inline-flex items-center gap-1.5 rounded-lg px-1 text-sm font-medium text-slate-500 transition-colors hover:text-slate-900">
                    <svg class="h-4 w-4 transition-transform group-hover:-translate-x-0.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M11.78 5.22a.75.75 0 0 1 0 1.06L8.06 10l3.72 3.72a.75.75 0 1 1-1.06 1.06l-4.25-4.25a.75.75 0 0 1 0-1.06l4.25-4.25a.75.75 0 0 1 1.06 0Z" clip-rule="evenodd"/></svg>
                    {{ __('welcome.panel.home') }}
                </a>
                <x-language-switcher />
            </div>

            <main class="mt-4 flex flex-1 items-start justify-center px-5 pb-10 sm:px-8 lg:mt-0 lg:items-center">
                <div class="cf-enter w-full max-w-md" style="--cf-delay: 0.15s">
                    <div class="rounded-3xl border border-slate-200/80 bg-white p-6 shadow-lift sm:p-8 lg:border-0 lg:p-0 lg:shadow-none">
                        @isset($title)
                            <h1 class="text-2xl font-semibold tracking-tight text-slate-900 sm:text-[28px]">{{ $title }}</h1>
                        @endisset
                        <div class="mt-5 space-y-5">
                            <x-flash />
                            {{ $slot }}
                        </div>
                    </div>
                </div>
            </main>

            <p class="px-5 pb-6 text-center text-xs text-slate-400 sm:px-8">© {{ now()->year }} {{ __('ui.app_name') }} · {{ __('welcome.footer') }}</p>
        </div>
    </div>
</body>
</html>
