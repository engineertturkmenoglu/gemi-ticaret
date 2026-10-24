@inject('supportedLocales', 'App\Domain\Localization\Services\SupportedLocales')
@php
    $featureIcons = [
        'reconciliation' => ['M12 3v17.25m0 0c-1.472 0-2.882.265-4.185.75M12 20.25c1.472 0 2.882.265 4.185.75M18.75 4.97A48.416 48.416 0 0 0 12 4.5c-2.291 0-4.545.16-6.75.47m13.5 0c1.01.143 2.01.317 3 .52m-3-.52 2.62 10.726c.122.499-.106 1.028-.589 1.202a5.988 5.988 0 0 1-2.031.352 5.988 5.988 0 0 1-2.031-.352c-.483-.174-.711-.703-.59-1.202L18.75 4.971Zm-16.5.52c.99-.203 1.99-.377 3-.52m0 0 2.62 10.726c.122.499-.106 1.028-.589 1.202a5.989 5.989 0 0 1-2.031.352 5.989 5.989 0 0 1-2.031-.352c-.483-.174-.711-.703-.59-1.202L5.25 4.971Z', 'from-brand-500 to-brand-700'],
        'laytime' => ['M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z', 'from-amber-400 to-orange-600'],
        'claims' => ['M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z', 'from-violet-500 to-fuchsia-600'],
        'field' => ['M10.5 1.5H8.25A2.25 2.25 0 0 0 6 3.75v16.5a2.25 2.25 0 0 0 2.25 2.25h7.5A2.25 2.25 0 0 0 18 20.25V3.75a2.25 2.25 0 0 0-2.25-2.25H13.5m-3 0V3h3V1.5m-3 0h3m-3 18.75h3', 'from-sky-400 to-cyan-600'],
        'finance' => ['M2.25 18 9 11.25l4.306 4.306a11.95 11.95 0 0 1 5.814-5.518l2.74-1.22m0 0-5.94-2.281m5.94 2.28-2.28 5.941', 'from-emerald-400 to-teal-600'],
        'ai' => ['M9.813 15.904 9 18.75l-.813-2.846a4.5 4.5 0 0 0-3.09-3.09L2.25 12l2.846-.813a4.5 4.5 0 0 0 3.09-3.09L9 5.25l.813 2.846a4.5 4.5 0 0 0 3.09 3.09L15.75 12l-2.846.813a4.5 4.5 0 0 0-3.09 3.09ZM18.259 8.715 18 9.75l-.259-1.035a3.375 3.375 0 0 0-2.455-2.456L14.25 6l1.036-.259a3.375 3.375 0 0 0 2.455-2.456L18 2.25l.259 1.035a3.375 3.375 0 0 0 2.456 2.456L21.75 6l-1.035.259a3.375 3.375 0 0 0-2.456 2.456Z', 'from-indigo-500 to-blue-600'],
    ];
    $flowIcons = [
        'vessel' => 'M3.75 13.5 12 9l8.25 4.5M5.25 12.75 6 18.75m12.75-6L18 18.75M12 9V3.75m0 0h3m-3 0H9M2.25 20.25c1.5 0 1.5-1.5 3-1.5s1.5 1.5 3 1.5 1.5-1.5 3-1.5 1.5 1.5 3 1.5 1.5-1.5 3-1.5 1.5 1.5 3 1.5',
        'port' => 'M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z',
        'truck' => 'M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12',
        'site' => 'M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21',
        'invoice' => 'M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z',
        'pnl' => 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z',
    ];
    $problemIcons = [
        'loss' => 'M12 3v17.25m0 0c-1.472 0-2.882.265-4.185.75M12 20.25c1.472 0 2.882.265 4.185.75M18.75 4.97A48.416 48.416 0 0 0 12 4.5c-2.291 0-4.545.16-6.75.47',
        'demurrage' => 'M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z',
        'invoice' => 'M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z',
        'timebar' => 'M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z',
    ];
    $audienceIcons = [
        'owner' => ['M2.25 18 9 11.25l4.306 4.306a11.95 11.95 0 0 1 5.814-5.518l2.74-1.22m0 0-5.94-2.281m5.94 2.28-2.28 5.941', 'bg-brand-50 text-brand-600 ring-brand-100'],
        'commercial' => ['M10.125 2.25h-4.5c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125v-9M10.125 2.25h.375a9 9 0 0 1 9 9v.375M10.125 2.25A3.375 3.375 0 0 1 13.5 5.625v1.5c0 .621.504 1.125 1.125 1.125h1.5a3.375 3.375 0 0 1 3.375 3.375M9 15l2.25 2.25L15 12', 'bg-violet-50 text-violet-600 ring-violet-100'],
        'operations' => ['M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z', 'bg-sky-50 text-sky-600 ring-sky-100'],
        'logistics' => ['M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25', 'bg-amber-50 text-amber-600 ring-amber-100'],
        'finance' => ['M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z', 'bg-emerald-50 text-emerald-600 ring-emerald-100'],
    ];
    $container = 'mx-auto w-full max-w-7xl px-5 sm:px-8';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $supportedLocales->direction(app()->getLocale()) }}" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="{{ __('welcome.hero.lede') }}">
    <meta name="theme-color" content="#0a1730">
    <title>{{ __('ui.app_name') }} · {{ __('welcome.title') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white text-slate-900" data-public-motion>
    {{-- Navigation: transparent over the hero, a solid navy ground once the page scrolls under it. --}}
    <nav class="fixed inset-x-0 top-0 z-50 text-white" data-public-nav aria-label="{{ __('ui.nav.main') }}">
        <div class="{{ $container }} flex h-16 items-center justify-between gap-4">
            <a href="{{ route('welcome') }}" class="flex items-center gap-2.5">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-brand-400 to-brass-500 font-bold text-white shadow-lg shadow-brand-950/40" aria-hidden="true">C</span>
                <span class="hidden text-[15px] font-semibold tracking-tight sm:inline">{{ __('ui.app_name') }}</span>
            </a>
            <div class="hidden items-center gap-7 text-sm font-medium text-white/75 lg:flex">
                @foreach (['features' => '#features', 'audiences' => '#audiences', 'flow' => '#flow', 'trust' => '#trust', 'faq' => '#faq'] as $key => $anchor)
                    <a href="{{ $anchor }}" class="transition-colors hover:text-white">{{ __('welcome.nav.'.$key) }}</a>
                @endforeach
            </div>
            <div class="flex items-center gap-2 sm:gap-3">
                <div class="hidden items-center gap-2 text-xs sm:flex" aria-label="{{ __('ui.language') }}">
                    @foreach ($supportedLocales->options() as $code => $native)
                        @if ($code === app()->getLocale())
                            <span class="font-semibold text-white">{{ $native }}</span>
                        @else
                            <a href="{{ route('locale.switch', $code) }}" hreflang="{{ $code }}" lang="{{ $code }}" class="text-white/60 hover:text-white">{{ $native }}</a>
                        @endif
                    @endforeach
                </div>
                <a href="{{ route('login') }}" class="whitespace-nowrap rounded-lg px-2.5 py-2 text-sm font-semibold text-white/90 transition-colors hover:bg-white/10 hover:text-white sm:px-3">{{ __('welcome.nav.login') }}</a>
                <a href="{{ route('register') }}" class="whitespace-nowrap rounded-lg bg-white px-3 py-2 text-sm font-semibold text-brand-700 shadow-sm transition hover:-translate-y-px hover:bg-brand-50 sm:px-3.5">{{ __('welcome.nav.register') }}</a>
            </div>
        </div>
    </nav>

    {{-- Hero --}}
    <header class="relative overflow-hidden bg-gradient-to-br from-navy-950 via-navy-900 to-brand-700 text-white">
        <div class="pointer-events-none absolute -right-40 -top-40" data-parallax="0.12" aria-hidden="true"><div class="cf-float h-[34rem] w-[34rem] rounded-full bg-brass-500/25 blur-3xl"></div></div>
        <div class="pointer-events-none absolute -bottom-48 -left-32" data-parallax="-0.06" aria-hidden="true"><div class="cf-drift h-[34rem] w-[34rem] rounded-full bg-brand-500/30 blur-3xl"></div></div>
        <div class="cf-shimmer pointer-events-none absolute inset-0 opacity-[0.07] [background-image:radial-gradient(circle_at_1px_1px,white_1px,transparent_0)] [background-size:28px_28px]" aria-hidden="true"></div>

        <div class="{{ $container }} relative grid items-center gap-14 pb-36 pt-32 lg:grid-cols-[minmax(0,1.08fr)_minmax(0,1fr)] lg:pb-44 lg:pt-40">
            <div>
                <p class="cf-enter inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-semibold uppercase tracking-[0.12em] text-brass-300 ring-1 ring-white/15">
                    <span class="relative flex h-2 w-2"><span class="cf-ping absolute inline-flex h-full w-full rounded-full bg-emerald-400"></span><span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-400"></span></span>
                    {{ __('welcome.hero.eyebrow') }}
                </p>
                <h1 class="cf-enter mt-6 text-4xl font-semibold leading-[1.08] tracking-tight sm:text-5xl lg:text-[56px] xl:text-[60px]" style="--cf-delay: 0.1s">
                    <span class="sr-only">{{ __('welcome.hero.title') }}</span>
                    <span aria-hidden="true">
                        {{ __('welcome.hero.title_lead') }}
                        <span class="text-brass-300" data-rotate-words='@json(__('welcome.hero.words'))'><span>{{ __('welcome.hero.words')[0] }}</span></span>
                        {{ __('welcome.hero.title_tail') }}
                        <span class="block bg-gradient-to-r from-white via-white to-brand-200 bg-clip-text text-transparent">{{ __('welcome.hero.title_after') }}</span>
                    </span>
                </h1>
                <p class="cf-enter mt-6 max-w-xl text-lg leading-relaxed text-white/75" style="--cf-delay: 0.2s">{{ __('welcome.hero.lede') }}</p>
                <div class="cf-enter mt-9 flex flex-col gap-3 sm:flex-row" style="--cf-delay: 0.3s">
                    <a href="{{ route('register') }}" class="group inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-brand-500 to-brass-500 px-6 py-3.5 text-base font-semibold text-white shadow-lg shadow-brand-950/40 transition hover:-translate-y-0.5 hover:brightness-110">
                        {{ __('welcome.hero.primary') }}
                        <svg class="h-5 w-5 transition-transform group-hover:translate-x-1" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M3 10a.75.75 0 0 1 .75-.75h10.638L10.23 5.29a.75.75 0 1 1 1.04-1.08l5.5 5.25a.75.75 0 0 1 0 1.08l-5.5 5.25a.75.75 0 1 1-1.04-1.08l4.158-3.96H3.75A.75.75 0 0 1 3 10Z" clip-rule="evenodd"/></svg>
                    </a>
                    <a href="{{ route('login') }}" class="inline-flex items-center justify-center rounded-xl bg-white/10 px-6 py-3.5 text-base font-semibold text-white ring-1 ring-white/20 transition hover:-translate-y-0.5 hover:bg-white/15">{{ __('welcome.hero.secondary') }}</a>
                </div>
                <p class="cf-enter mt-6 text-sm text-white/55" style="--cf-delay: 0.4s">{{ __('welcome.hero.note') }}</p>

                {{-- A ship on her way: the route every operation starts from. --}}
                <div class="cf-enter mt-10 max-w-xl" style="--cf-delay: 0.5s" aria-hidden="true">
                    <div class="flex items-center justify-between text-xs font-medium text-white/60">
                        <span>{{ __('welcome.hero.route_from') }}</span>
                        <span class="rounded-full bg-white/10 px-2.5 py-0.5 text-[11px] text-brass-300 ring-1 ring-white/10">{{ __('welcome.hero.route_label') }}</span>
                        <span>{{ __('welcome.hero.route_to') }}</span>
                    </div>
                    <div class="relative mt-2 h-10">
                        <div class="absolute inset-x-[7%] top-1/2 border-t-2 border-dashed border-white/25"></div>
                        <span class="absolute left-[7%] top-1/2 h-3 w-3 -translate-x-1/2 -translate-y-1/2 rounded-full bg-violet-400 ring-4 ring-violet-400/20"></span>
                        <span class="absolute left-[93%] top-1/2 h-3 w-3 -translate-x-1/2 -translate-y-1/2 rounded-full bg-brass-400 ring-4 ring-brass-400/20"></span>
                        <span class="cf-ship absolute top-1/2">
                            <span class="cf-ship-hull flex h-9 w-9 -translate-x-1/2 -translate-y-1/2 items-center justify-center rounded-full bg-white text-brand-700 shadow-lg shadow-brand-950/40">
                                <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 13.5 12 9l8.25 4.5M5.25 12.75 6 18.75m12.75-6L18 18.75M12 9V3.75"/></svg>
                            </span>
                        </span>
                    </div>
                </div>
            </div>

            <div class="relative lg:pl-6">
                <div class="cf-enter" style="--cf-delay: 0.35s">
                    @include('partials.sample-operation', ['id' => 'hero'])
                </div>
                {{-- What the board says on its own, floating beside it. --}}
                <div class="pointer-events-none absolute -left-6 -top-8 hidden xl:block" aria-hidden="true">
                    <div class="cf-float cf-enter flex items-center gap-2 rounded-xl bg-white px-3 py-2 text-xs font-medium text-slate-700 shadow-lift" style="--cf-delay: 1.1s">
                        <span class="flex h-6 w-6 items-center justify-center rounded-lg bg-amber-100 text-amber-600">⚠</span>
                        31 AL 114 · −45 kg
                    </div>
                </div>
                <div class="pointer-events-none absolute -bottom-7 -right-4 hidden xl:block" aria-hidden="true">
                    <div class="cf-drift cf-enter flex items-center gap-2 rounded-xl bg-white px-3 py-2 text-xs font-medium text-slate-700 shadow-lift" style="--cf-delay: 1.3s">
                        <span class="flex h-6 w-6 items-center justify-center rounded-lg bg-emerald-100 text-emerald-600">✓</span>
                        Laytime statement · PDF
                    </div>
                </div>
            </div>
        </div>

        {{-- The sea at the foot of the hero, moving. --}}
        <div class="pointer-events-none absolute inset-x-0 bottom-0 h-24 overflow-hidden" aria-hidden="true">
            <svg class="cf-wave-slow absolute bottom-3 left-0 h-20 w-[200%] text-white/10" viewBox="0 0 2400 80" preserveAspectRatio="none"><path fill="currentColor" d="M0 40 Q150 10 300 40 T600 40 T900 40 T1200 40 T1500 40 T1800 40 T2100 40 T2400 40 V80 H0Z"/></svg>
            <svg class="cf-wave absolute bottom-0 left-0 h-16 w-[200%] text-white" viewBox="0 0 2400 64" preserveAspectRatio="none"><path fill="currentColor" d="M0 32 Q150 8 300 32 T600 32 T900 32 T1200 32 T1500 32 T1800 32 T2100 32 T2400 32 V64 H0Z"/></svg>
        </div>
    </header>

    <main>
        {{-- What it adds up to, counted. --}}
        <section class="{{ $container }} relative z-10 -mt-12">
            <dl class="grid grid-cols-2 gap-6 rounded-3xl border border-slate-200/80 bg-white p-6 shadow-lift sm:p-8 lg:grid-cols-4 lg:divide-x lg:divide-slate-100" data-reveal data-count-group>
                @foreach (__('welcome.stats') as $stat)
                    <div class="flex flex-col items-center text-center lg:px-4">
                        <dd class="order-1 bg-gradient-to-r from-brand-600 to-brass-600 bg-clip-text text-3xl font-semibold tracking-tight text-transparent sm:text-4xl">
                            <span data-count-to="{{ $stat['value'] }}">{{ $stat['value'] }}</span>{{ $stat['suffix'] }}
                        </dd>
                        <dt class="order-2 mt-2 text-sm leading-snug text-slate-500">{{ $stat['label'] }}</dt>
                    </div>
                @endforeach
            </dl>
        </section>

        {{-- The problem: where money leaks, in figures. --}}
        <section class="{{ $container }} py-24 sm:py-28">
            @include('partials.welcome.heading', ['eyebrow' => __('welcome.problems.eyebrow'), 'title' => __('welcome.problems.title'), 'lede' => __('welcome.problems.lede'), 'eyebrowClass' => 'text-red-600'])

            <div class="mt-14 grid gap-6 md:grid-cols-2 xl:grid-cols-4" data-reveal-group>
                @foreach (__('welcome.problems.items') as $key => $problem)
                    <article class="group flex flex-col rounded-3xl border border-slate-200/80 bg-white p-6 shadow-soft transition hover:-translate-y-1 hover:shadow-lift" data-reveal>
                        <div class="flex items-center justify-between gap-3">
                            <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-red-50 text-red-600 ring-1 ring-red-100" aria-hidden="true">
                                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $problemIcons[$key] }}"/></svg>
                            </span>
                            <span class="text-2xl font-semibold tabular-nums tracking-tight text-red-600">{{ $problem['amount'] }}</span>
                        </div>
                        <h3 class="mt-5 text-lg font-semibold text-slate-900">{{ $problem['title'] }}</h3>
                        <p class="mt-1.5 min-h-[2.75rem] text-sm leading-relaxed text-slate-500">{{ $problem['example'] }}</p>
                        <div class="mt-4 border-t border-slate-100 pt-4">
                            <p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('welcome.problems.answer') }}</p>
                            <p class="mt-1.5 text-sm leading-relaxed text-slate-700">{{ $problem['solution'] }}</p>
                        </div>
                    </article>
                @endforeach
            </div>

            <div class="mt-8 flex flex-col items-center justify-between gap-3 rounded-2xl bg-gradient-to-r from-red-50 via-white to-emerald-50 px-6 py-5 ring-1 ring-slate-200/80 sm:flex-row" data-reveal>
                <p class="text-sm text-slate-500">{{ __('welcome.problems.note') }}</p>
                <p class="text-sm font-medium text-slate-700">{{ __('welcome.problems.total_label') }} <span class="ml-2 text-2xl font-semibold tabular-nums text-red-600">{{ __('welcome.problems.total') }}</span></p>
            </div>
        </section>

        {{-- Who it is for --}}
        <section id="audiences" class="scroll-mt-20 bg-gradient-to-b from-slate-50 to-white py-24 sm:py-28">
            <div class="{{ $container }}">
                @include('partials.welcome.heading', ['eyebrow' => __('welcome.audiences.eyebrow'), 'title' => __('welcome.audiences.title'), 'lede' => __('welcome.audiences.lede')])

                <div class="mt-14 grid gap-5 md:grid-cols-2 xl:grid-cols-5" data-reveal-group>
                    @foreach (__('welcome.audiences.items') as $key => $audience)
                        <article @class(['rounded-3xl border border-slate-200/80 bg-white p-6 shadow-soft transition hover:-translate-y-1 hover:shadow-lift', 'md:col-span-2 xl:col-span-1' => $loop->first]) data-reveal>
                            <span class="flex h-11 w-11 items-center justify-center rounded-2xl ring-1 ring-inset {{ $audienceIcons[$key][1] }}" aria-hidden="true">
                                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $audienceIcons[$key][0] }}"/></svg>
                            </span>
                            <h3 class="mt-4 font-semibold text-slate-900">{{ $audience['title'] }}</h3>
                            <ul class="mt-3 space-y-2">
                                @foreach ($audience['points'] as $point)
                                    <li class="flex gap-2 text-sm leading-snug text-slate-600">
                                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-emerald-500" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 0 1 .143 1.052l-8 10.5a.75.75 0 0 1-1.127.075l-4.5-4.5a.75.75 0 0 1 1.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 0 1 1.05-.143Z" clip-rule="evenodd"/></svg>
                                        {{ $point }}
                                    </li>
                                @endforeach
                            </ul>
                        </article>
                    @endforeach
                </div>
            </div>
        </section>

        {{-- Features --}}
        <section id="features" class="{{ $container }} scroll-mt-20 py-24 sm:py-28">
            @include('partials.welcome.heading', ['eyebrow' => __('welcome.features.eyebrow'), 'title' => __('welcome.features.title'), 'lede' => __('welcome.features.lede')])

            <div class="mt-14 grid gap-6 sm:grid-cols-2 lg:grid-cols-3" data-reveal-group>
                @foreach (__('welcome.features.items') as $key => $feature)
                    <article class="group relative overflow-hidden rounded-3xl border border-slate-200/80 bg-white p-7 shadow-soft transition hover:-translate-y-1 hover:shadow-lift" data-reveal>
                        <div class="pointer-events-none absolute -right-12 -top-12 h-32 w-32 rounded-full bg-gradient-to-br {{ $featureIcons[$key][1] }} opacity-10 blur-2xl transition group-hover:opacity-25" aria-hidden="true"></div>
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-gradient-to-br {{ $featureIcons[$key][1] }} text-white shadow-md transition group-hover:scale-105" aria-hidden="true">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $featureIcons[$key][0] }}"/></svg>
                        </span>
                        <h3 class="mt-5 text-lg font-semibold text-slate-900">{{ $feature['title'] }}</h3>
                        <p class="mt-2 text-[15px] leading-relaxed text-slate-600">{{ $feature['body'] }}</p>
                    </article>
                @endforeach
            </div>
        </section>

        {{-- The chain, filling in step by step. --}}
        <section id="flow" class="scroll-mt-20 bg-gradient-to-b from-slate-50 to-white py-24 sm:py-28">
            <div class="{{ $container }}">
                @include('partials.welcome.heading', ['eyebrow' => __('welcome.flow.eyebrow'), 'title' => __('welcome.flow.title'), 'lede' => __('welcome.flow.lede')])

                <ol class="relative mt-16 grid gap-10 sm:grid-cols-2 lg:grid-cols-6 lg:gap-4" data-chain>
                    <li class="pointer-events-none absolute left-[8.33%] right-[8.33%] top-7 hidden h-1 overflow-hidden rounded-full bg-slate-200 lg:block" aria-hidden="true">
                        <span class="cf-chain-fill block h-full w-full rounded-full bg-gradient-to-r from-brand-500 via-brass-500 to-emerald-500"></span>
                    </li>
                    @foreach (__('welcome.flow.steps') as $key => $step)
                        <li class="cf-chain-step relative flex flex-col items-center text-center" style="--i: {{ $loop->index }}">
                            <span class="relative flex h-14 w-14 items-center justify-center rounded-2xl bg-white text-brand-600 shadow-lift ring-1 ring-slate-200">
                                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $flowIcons[$key] }}"/></svg>
                                <span class="absolute -right-2 -top-2 flex h-6 w-6 items-center justify-center rounded-full bg-gradient-to-br from-brand-500 to-brass-500 text-[11px] font-bold text-white">{{ $loop->iteration }}</span>
                            </span>
                            <h3 class="mt-4 font-semibold text-slate-900">{{ $step['title'] }}</h3>
                            <p class="mt-1 max-w-[12rem] text-sm leading-snug text-slate-500">{{ $step['body'] }}</p>
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>

        {{-- A day with CargoFlow --}}
        <section class="{{ $container }} py-24 sm:py-28">
            <div class="grid gap-14 lg:grid-cols-[minmax(0,0.9fr)_minmax(0,1.1fr)] lg:items-start">
                <div class="lg:sticky lg:top-28">
                    @include('partials.welcome.heading', ['eyebrow' => __('welcome.day.eyebrow'), 'title' => __('welcome.day.title'), 'lede' => __('welcome.day.lede'), 'align' => 'left'])
                    {{-- The board the day starts on, on its own navy ground. --}}
                    <div class="relative mt-10 hidden overflow-hidden rounded-3xl bg-gradient-to-br from-navy-950 via-navy-900 to-brand-700 p-6 shadow-lift lg:block" data-reveal>
                        <div class="cf-float pointer-events-none absolute -right-16 -top-16 h-48 w-48 rounded-full bg-brass-500/25 blur-3xl" aria-hidden="true"></div>
                        <div class="relative">
                            @include('partials.sample-operation', ['id' => 'day'])
                        </div>
                    </div>
                </div>
                <ol class="relative space-y-5 before:absolute before:bottom-6 before:left-[27px] before:top-6 before:w-px before:bg-gradient-to-b before:from-brand-200 before:via-brass-300 before:to-emerald-200" data-reveal-group>
                    @foreach (__('welcome.day.items') as $moment)
                        <li class="relative flex gap-5" data-reveal>
                            <span class="relative z-10 flex h-14 w-14 shrink-0 flex-col items-center justify-center rounded-2xl bg-white text-center shadow-lift ring-1 ring-slate-200">
                                <span class="text-sm font-semibold tabular-nums text-brand-700">{{ $moment['time'] }}</span>
                            </span>
                            <div class="flex-1 rounded-2xl border border-slate-200/80 bg-white px-5 py-4 shadow-soft">
                                <h3 class="font-semibold text-slate-900">{{ $moment['title'] }}</h3>
                                <p class="mt-1 text-sm leading-relaxed text-slate-600">{{ $moment['body'] }}</p>
                            </div>
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>

        {{-- Trust: the audit chain, linking itself. --}}
        <section id="trust" class="scroll-mt-20 bg-gradient-to-b from-slate-50 to-white py-24 sm:py-28">
            <div class="{{ $container }} grid items-center gap-14 lg:grid-cols-2">
                <div>
                    @include('partials.welcome.heading', ['eyebrow' => __('welcome.trust.eyebrow'), 'title' => __('welcome.trust.title'), 'align' => 'left'])
                    <ul class="mt-8 space-y-5" data-reveal-group>
                        @foreach (__('welcome.trust.items') as $item)
                            <li class="flex gap-4" data-reveal>
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 ring-1 ring-emerald-100" aria-hidden="true">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z"/></svg>
                                </span>
                                <p class="pt-2 text-[15px] leading-relaxed text-slate-700">{{ $item }}</p>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-navy-950 to-navy-800 p-8 text-white shadow-lift" data-hash aria-hidden="true">
                    <div class="cf-float pointer-events-none absolute -right-20 -top-20 h-60 w-60 rounded-full bg-brand-500/30 blur-3xl"></div>
                    <div class="relative font-mono text-xs">
                        <div class="pointer-events-none absolute -left-4 bottom-10 top-5 w-px bg-white/15">
                            <span class="cf-hash-pulse absolute -left-[3px] h-2 w-2 rounded-full bg-brass-300 shadow-[0_0_12px_2px] shadow-brass-400"></span>
                        </div>
                        <div class="space-y-3">
                            @foreach ([['6827', 'invoice.approved', '9f2c…a71e'], ['6828', 'laytime.override', '41b0…c93d'], ['6829', 'case.recovered', 'e7aa…0b52'], ['6830', 'trip.recorded', '1c5d…f8a4'], ['6831', 'report.exported', '7b3e…22c9']] as [$seq, $event, $hash])
                                <div class="cf-hash-row relative flex items-center gap-3 rounded-xl bg-white/[0.06] px-4 py-3 ring-1 ring-white/10" style="--i: {{ $loop->index }}">
                                    <span class="text-white/40">#{{ $seq }}</span>
                                    <span class="flex-1 truncate text-white/85">{{ $event }}</span>
                                    <span class="text-brass-300">{{ $hash }}</span>
                                </div>
                            @endforeach
                        </div>
                        <p class="cf-hash-row pt-4 text-[11px] text-emerald-300" style="--i: 5">✓ {{ __('welcome.trust.chain_ok') }}</p>
                    </div>
                </div>
            </div>
        </section>

        {{-- Questions --}}
        <section id="faq" class="{{ $container }} scroll-mt-20 py-24 sm:py-28">
            @include('partials.welcome.heading', ['eyebrow' => __('welcome.faq.eyebrow'), 'title' => __('welcome.faq.title')])
            <div class="mx-auto mt-12 grid max-w-5xl gap-4 md:grid-cols-2" data-reveal-group>
                @foreach (__('welcome.faq.items') as $item)
                    <details class="group rounded-2xl border border-slate-200/80 bg-white px-5 py-4 shadow-soft open:shadow-lift" data-reveal>
                        <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold text-slate-900 [&::-webkit-details-marker]:hidden">
                            {{ $item['q'] }}
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand-600 transition group-open:rotate-45" aria-hidden="true">+</span>
                        </summary>
                        <p class="mt-3 text-[15px] leading-relaxed text-slate-600">{{ $item['a'] }}</p>
                    </details>
                @endforeach
            </div>
        </section>

        {{-- Call to action --}}
        <section class="{{ $container }} pb-24 sm:pb-28">
            <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-brand-700 via-brand-600 to-brass-600 px-8 py-16 text-center text-white shadow-lift sm:px-14" data-reveal>
                <div class="cf-shimmer pointer-events-none absolute inset-0 opacity-10 [background-image:radial-gradient(circle_at_1px_1px,white_1px,transparent_0)] [background-size:24px_24px]" aria-hidden="true"></div>
                <div class="cf-float pointer-events-none absolute -left-16 -top-16 h-56 w-56 rounded-full bg-white/10 blur-2xl" aria-hidden="true"></div>
                <h2 class="relative text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('welcome.cta.title') }}</h2>
                <p class="relative mx-auto mt-4 max-w-xl text-lg text-white/80">{{ __('welcome.cta.lede') }}</p>
                <div class="relative mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                    <a href="{{ route('register') }}" class="inline-flex items-center justify-center rounded-xl bg-white px-6 py-3.5 font-semibold text-brand-700 shadow-md transition hover:-translate-y-0.5 hover:bg-brand-50">{{ __('welcome.hero.primary') }}</a>
                    <a href="{{ route('login') }}" class="inline-flex items-center justify-center rounded-xl bg-white/10 px-6 py-3.5 font-semibold text-white ring-1 ring-white/30 transition hover:-translate-y-0.5 hover:bg-white/15">{{ __('welcome.hero.secondary') }}</a>
                </div>
            </div>
        </section>
    </main>

    <footer class="border-t border-slate-200">
        <div class="{{ $container }} flex flex-col items-center justify-between gap-4 py-8 text-sm text-slate-500 sm:flex-row">
            <p class="flex items-center gap-2">
                <span class="flex h-6 w-6 items-center justify-center rounded-md bg-gradient-to-br from-brand-500 to-brass-500 text-[11px] font-bold text-white" aria-hidden="true">C</span>
                © {{ now()->year }} {{ __('ui.app_name') }} · {{ __('welcome.footer') }}
            </p>
            <x-language-switcher />
        </div>
    </footer>
</body>
</html>
