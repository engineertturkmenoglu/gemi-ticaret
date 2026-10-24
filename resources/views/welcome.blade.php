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
<body class="bg-white text-slate-900">
    {{-- Hero --}}
    <header class="relative overflow-hidden bg-gradient-to-br from-navy-950 via-navy-900 to-brand-700 text-white">
        <div class="pointer-events-none absolute -right-40 -top-40 h-[34rem] w-[34rem] rounded-full bg-brass-500/25 blur-3xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -bottom-48 -left-32 h-[34rem] w-[34rem] rounded-full bg-brand-500/30 blur-3xl" aria-hidden="true"></div>
        <div class="pointer-events-none absolute inset-0 opacity-[0.07] [background-image:radial-gradient(circle_at_1px_1px,white_1px,transparent_0)] [background-size:28px_28px]" aria-hidden="true"></div>

        <nav class="relative mx-auto flex max-w-7xl items-center justify-between gap-4 px-5 py-5 sm:px-8">
            <a href="{{ route('welcome') }}" class="flex items-center gap-2.5">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-gradient-to-br from-brand-400 to-brass-500 font-bold text-white shadow-lg shadow-brand-950/40" aria-hidden="true">C</span>
                <span class="text-[15px] font-semibold tracking-tight">{{ __('ui.app_name') }}</span>
            </a>
            <div class="hidden items-center gap-8 text-sm font-medium text-white/75 md:flex">
                <a href="#features" class="hover:text-white">{{ __('welcome.nav.features') }}</a>
                <a href="#flow" class="hover:text-white">{{ __('welcome.nav.flow') }}</a>
                <a href="#trust" class="hover:text-white">{{ __('welcome.nav.trust') }}</a>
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
                <a href="{{ route('login') }}" class="rounded-lg px-3 py-2 text-sm font-semibold text-white/90 hover:bg-white/10 hover:text-white">{{ __('welcome.nav.login') }}</a>
                <a href="{{ route('register') }}" class="rounded-lg bg-white px-3.5 py-2 text-sm font-semibold text-brand-700 shadow-sm hover:bg-brand-50">{{ __('welcome.nav.register') }}</a>
            </div>
        </nav>

        <div class="relative mx-auto grid max-w-7xl items-center gap-12 px-5 pb-28 pt-10 sm:px-8 lg:grid-cols-[minmax(0,1.1fr)_minmax(0,1fr)] lg:pb-36 lg:pt-16">
            <div>
                <p class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-xs font-semibold uppercase tracking-[0.12em] text-brass-300 ring-1 ring-white/15">
                    <span class="relative flex h-2 w-2"><span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span><span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-400"></span></span>
                    {{ __('welcome.hero.eyebrow') }}
                </p>
                <h1 class="mt-6 text-4xl font-semibold leading-[1.08] tracking-tight sm:text-5xl lg:text-[58px]">{{ __('welcome.hero.title') }}</h1>
                <p class="mt-6 max-w-xl text-lg leading-relaxed text-white/75">{{ __('welcome.hero.lede') }}</p>
                <div class="mt-9 flex flex-col gap-3 sm:flex-row">
                    <a href="{{ route('register') }}" class="inline-flex items-center justify-center gap-2 rounded-xl bg-gradient-to-r from-brand-500 to-brass-500 px-6 py-3.5 text-base font-semibold text-white shadow-lg shadow-brand-950/40 transition hover:brightness-110">
                        {{ __('welcome.hero.primary') }}
                        <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M3 10a.75.75 0 0 1 .75-.75h10.638L10.23 5.29a.75.75 0 1 1 1.04-1.08l5.5 5.25a.75.75 0 0 1 0 1.08l-5.5 5.25a.75.75 0 1 1-1.04-1.08l4.158-3.96H3.75A.75.75 0 0 1 3 10Z" clip-rule="evenodd"/></svg>
                    </a>
                    <a href="{{ route('login') }}" class="inline-flex items-center justify-center rounded-xl bg-white/10 px-6 py-3.5 text-base font-semibold text-white ring-1 ring-white/20 transition hover:bg-white/15">{{ __('welcome.hero.secondary') }}</a>
                </div>
                <p class="mt-6 text-sm text-white/55">{{ __('welcome.hero.note') }}</p>
            </div>
            <div class="lg:pl-6">
                @include('partials.sample-operation', ['dark' => true])
            </div>
        </div>

        <svg class="absolute inset-x-0 -bottom-px h-20 w-full text-white" viewBox="0 0 1440 80" preserveAspectRatio="none" aria-hidden="true"><path fill="currentColor" d="M0 40c240 40 480 40 720 0s480-40 720 0v40H0Z"/></svg>
    </header>

    <main>
        {{-- What it adds up to --}}
        <section class="relative mx-auto -mt-10 max-w-6xl px-5 sm:px-8">
            <dl class="grid grid-cols-2 gap-4 rounded-3xl border border-slate-200/80 bg-white p-6 shadow-lift sm:p-8 lg:grid-cols-4">
                @foreach (__('welcome.stats') as $stat)
                    <div class="flex flex-col text-center">
                        <dt class="order-2 mt-1 text-sm leading-snug text-slate-500">{{ $stat['label'] }}</dt>
                        <dd class="bg-gradient-to-r from-brand-600 to-brass-600 bg-clip-text text-2xl font-semibold tracking-tight text-transparent sm:text-3xl">{{ $stat['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>

        {{-- Features --}}
        <section id="features" class="mx-auto max-w-7xl scroll-mt-10 px-5 py-24 sm:px-8">
            <div class="mx-auto max-w-2xl text-center">
                <p class="eyebrow">{{ __('welcome.nav.features') }}</p>
                <h2 class="mt-3 text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('welcome.features.title') }}</h2>
                <p class="mt-4 text-lg leading-relaxed text-slate-600">{{ __('welcome.features.lede') }}</p>
            </div>
            <div class="mt-14 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
                @foreach (__('welcome.features.items') as $key => $feature)
                    <article class="group relative overflow-hidden rounded-3xl border border-slate-200/80 bg-white p-7 shadow-soft transition hover:-translate-y-1 hover:shadow-lift">
                        <div class="pointer-events-none absolute -right-12 -top-12 h-32 w-32 rounded-full bg-gradient-to-br {{ $featureIcons[$key][1] }} opacity-10 blur-2xl transition group-hover:opacity-20" aria-hidden="true"></div>
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-gradient-to-br {{ $featureIcons[$key][1] }} text-white shadow-md" aria-hidden="true">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $featureIcons[$key][0] }}"/></svg>
                        </span>
                        <h3 class="mt-5 text-lg font-semibold text-slate-900">{{ $feature['title'] }}</h3>
                        <p class="mt-2 text-[15px] leading-relaxed text-slate-600">{{ $feature['body'] }}</p>
                    </article>
                @endforeach
            </div>
        </section>

        {{-- The chain --}}
        <section id="flow" class="scroll-mt-10 bg-gradient-to-b from-slate-50 to-white py-24">
            <div class="mx-auto max-w-7xl px-5 sm:px-8">
                <div class="mx-auto max-w-2xl text-center">
                    <p class="eyebrow">{{ __('welcome.nav.flow') }}</p>
                    <h2 class="mt-3 text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('welcome.flow.title') }}</h2>
                    <p class="mt-4 text-lg leading-relaxed text-slate-600">{{ __('welcome.flow.lede') }}</p>
                </div>
                <ol class="relative mt-16 grid gap-8 sm:grid-cols-2 lg:grid-cols-6 lg:gap-4">
                    <div class="pointer-events-none absolute left-[8%] right-[8%] top-7 hidden h-0.5 bg-gradient-to-r from-brand-300 via-brass-400 to-emerald-400 lg:block" aria-hidden="true"></div>
                    @foreach (__('welcome.flow.steps') as $key => $step)
                        <li class="relative flex flex-col items-center text-center">
                            <span class="relative flex h-14 w-14 items-center justify-center rounded-2xl bg-white text-brand-600 shadow-lift ring-1 ring-slate-200">
                                <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $flowIcons[$key] }}"/></svg>
                                <span class="absolute -right-2 -top-2 flex h-6 w-6 items-center justify-center rounded-full bg-gradient-to-br from-brand-500 to-brass-500 text-[11px] font-bold text-white">{{ $loop->iteration }}</span>
                            </span>
                            <h3 class="mt-4 font-semibold text-slate-900">{{ $step['title'] }}</h3>
                            <p class="mt-1 text-sm leading-snug text-slate-500">{{ $step['body'] }}</p>
                        </li>
                    @endforeach
                </ol>
            </div>
        </section>

        {{-- Trust --}}
        <section id="trust" class="mx-auto max-w-7xl scroll-mt-10 px-5 py-24 sm:px-8">
            <div class="grid items-center gap-12 lg:grid-cols-2">
                <div>
                    <p class="eyebrow">{{ __('welcome.nav.trust') }}</p>
                    <h2 class="mt-3 text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('welcome.trust.title') }}</h2>
                    <ul class="mt-8 space-y-5">
                        @foreach (__('welcome.trust.items') as $item)
                            <li class="flex gap-4">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-600 ring-1 ring-emerald-100" aria-hidden="true">
                                    <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z"/></svg>
                                </span>
                                <p class="pt-2 text-[15px] leading-relaxed text-slate-700">{{ $item }}</p>
                            </li>
                        @endforeach
                    </ul>
                </div>
                {{-- An audit chain, drawn: each entry carries the hash of the one before. --}}
                <div class="relative overflow-hidden rounded-3xl bg-gradient-to-br from-navy-950 to-navy-800 p-8 text-white shadow-lift" aria-hidden="true">
                    <div class="pointer-events-none absolute -right-20 -top-20 h-60 w-60 rounded-full bg-brand-500/30 blur-3xl"></div>
                    <div class="relative space-y-3 font-mono text-xs">
                        @foreach ([['6827', 'invoice.approved', '9f2c…a71e'], ['6828', 'laytime.override', '41b0…c93d'], ['6829', 'case.recovered', 'e7aa…0b52'], ['6830', 'trip.recorded', '1c5d…f8a4']] as [$seq, $event, $hash])
                            <div class="flex items-center gap-3 rounded-xl bg-white/[0.06] px-4 py-3 ring-1 ring-white/10">
                                <span class="text-white/40">#{{ $seq }}</span>
                                <span class="flex-1 text-white/85">{{ $event }}</span>
                                <span class="text-brass-300">{{ $hash }}</span>
                            </div>
                            @unless ($loop->last)
                                <div class="ml-8 h-3 w-px bg-gradient-to-b from-brass-400 to-transparent"></div>
                            @endunless
                        @endforeach
                        <p class="pt-3 text-[11px] text-emerald-300">✓ HMAC-SHA256 chain verified</p>
                    </div>
                </div>
            </div>
        </section>

        {{-- Call to action --}}
        <section class="mx-auto max-w-7xl px-5 pb-24 sm:px-8">
            <div class="relative overflow-hidden rounded-3xl bg-gradient-to-r from-brand-700 via-brand-600 to-brass-600 px-8 py-14 text-center text-white shadow-lift sm:px-14">
                <div class="pointer-events-none absolute inset-0 opacity-10 [background-image:radial-gradient(circle_at_1px_1px,white_1px,transparent_0)] [background-size:24px_24px]" aria-hidden="true"></div>
                <h2 class="relative text-3xl font-semibold tracking-tight sm:text-4xl">{{ __('welcome.cta.title') }}</h2>
                <p class="relative mx-auto mt-4 max-w-xl text-lg text-white/80">{{ __('welcome.cta.lede') }}</p>
                <div class="relative mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                    <a href="{{ route('register') }}" class="inline-flex items-center justify-center rounded-xl bg-white px-6 py-3.5 font-semibold text-brand-700 shadow-md hover:bg-brand-50">{{ __('welcome.hero.primary') }}</a>
                    <a href="{{ route('login') }}" class="inline-flex items-center justify-center rounded-xl bg-white/10 px-6 py-3.5 font-semibold text-white ring-1 ring-white/30 hover:bg-white/15">{{ __('welcome.hero.secondary') }}</a>
                </div>
            </div>
        </section>
    </main>

    <footer class="border-t border-slate-200">
        <div class="mx-auto flex max-w-7xl flex-col items-center justify-between gap-4 px-5 py-8 text-sm text-slate-500 sm:flex-row sm:px-8">
            <p class="flex items-center gap-2">
                <span class="flex h-6 w-6 items-center justify-center rounded-md bg-gradient-to-br from-brand-500 to-brass-500 text-[11px] font-bold text-white" aria-hidden="true">C</span>
                © {{ now()->year }} {{ __('ui.app_name') }} · {{ __('welcome.footer') }}
            </p>
            <x-language-switcher />
        </div>
    </footer>
</body>
</html>
