<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $textDirection }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0a1730">
    <link rel="manifest" href="/manifest.webmanifest">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ __('ui.app_name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh" x-data="{ navOpen: false }" @keydown.escape.window="navOpen = false">
    <a href="#content" class="sr-only focus:not-sr-only focus:absolute focus:left-2 focus:top-2 focus:z-50 focus:rounded focus:bg-white focus:px-3 focus:py-2">{{ __('ui.skip_to_content') }}</a>

    @php
        $navItems = array_values(array_filter($mainNav ?? [], fn (array $item): bool => $item['visible']));
        $recordItems = array_values(array_filter($recordsNav ?? [], fn (array $item): bool => $item['visible']));
        // One rule for every navigation link, so the page you are on is marked the same way everywhere:
        // a lighter ground, white text and an accent icon.
        $navLink = fn (bool $active): array => [
            'group flex min-h-10 items-center gap-3 rounded-lg px-3 text-sm transition-colors',
            'bg-white/10 font-semibold text-white shadow-sm shadow-black/10' => $active,
            'font-medium text-slate-300 hover:bg-white/5 hover:text-white' => ! $active,
        ];
        $iconClass = fn (bool $active): string => 'h-5 w-5 shrink-0 '.($active ? 'text-brass-300' : 'text-slate-400 group-hover:text-slate-200');
        // Outline icons (24px grid), one per destination; a destination without one simply has none.
        $icons = [
            'dashboard' => 'm2.25 12 8.954-8.955a1.126 1.126 0 0 1 1.591 0L21.75 12M4.5 9.75v10.125c0 .621.504 1.125 1.125 1.125H9.75v-4.875c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125V21h4.125c.621 0 1.125-.504 1.125-1.125V9.75M8.25 21h8.25',
            'operations.index' => 'M3.75 6A2.25 2.25 0 0 1 6 3.75h2.25A2.25 2.25 0 0 1 10.5 6v2.25a2.25 2.25 0 0 1-2.25 2.25H6a2.25 2.25 0 0 1-2.25-2.25V6ZM3.75 15.75A2.25 2.25 0 0 1 6 13.5h2.25a2.25 2.25 0 0 1 2.25 2.25V18a2.25 2.25 0 0 1-2.25 2.25H6A2.25 2.25 0 0 1 3.75 18v-2.25ZM13.5 6a2.25 2.25 0 0 1 2.25-2.25H18A2.25 2.25 0 0 1 20.25 6v2.25A2.25 2.25 0 0 1 18 10.5h-2.25a2.25 2.25 0 0 1-2.25-2.25V6ZM13.5 15.75a2.25 2.25 0 0 1 2.25-2.25H18a2.25 2.25 0 0 1 2.25 2.25V18A2.25 2.25 0 0 1 18 20.25h-2.25A2.25 2.25 0 0 1 13.5 18v-2.25Z',
            'live.show' => 'M9.348 14.652a3.75 3.75 0 0 1 0-5.304m5.304 0a3.75 3.75 0 0 1 0 5.304m-7.425 2.121a6.75 6.75 0 0 1 0-9.546m9.546 0a6.75 6.75 0 0 1 0 9.546M5.106 18.894c-3.808-3.807-3.808-9.98 0-13.788m13.788 0c3.808 3.807 3.808 9.98 0 13.788M12 12h.008v.008H12V12Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z',
            'reports.index' => 'M10.5 6a7.5 7.5 0 1 0 7.5 7.5h-7.5V6Z M13.5 10.5H21A7.5 7.5 0 0 0 13.5 3v7.5Z',
            'executive.show' => 'M3 13.125C3 12.504 3.504 12 4.125 12h2.25c.621 0 1.125.504 1.125 1.125v6.75C7.5 20.496 6.996 21 6.375 21h-2.25A1.125 1.125 0 0 1 3 19.875v-6.75ZM9.75 8.625c0-.621.504-1.125 1.125-1.125h2.25c.621 0 1.125.504 1.125 1.125v11.25c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V8.625ZM16.5 4.125c0-.621.504-1.125 1.125-1.125h2.25C20.496 3 21 3.504 21 4.125v15.75c0 .621-.504 1.125-1.125 1.125h-2.25a1.125 1.125 0 0 1-1.125-1.125V4.125Z',
            'anomalies.index' => 'M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z',
            'invoices.index' => 'M19.5 14.25v-2.625a3.375 3.375 0 0 0-3.375-3.375h-1.5A1.125 1.125 0 0 1 13.5 7.125v-1.5a3.375 3.375 0 0 0-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 0 0-9-9Z',
            'cases.index' => 'M20.25 14.15v4.25c0 1.094-.787 2.036-1.872 2.18-2.087.277-4.216.42-6.378.42s-4.291-.143-6.378-.42c-1.085-.144-1.872-1.086-1.872-2.18v-4.25m16.5 0a2.18 2.18 0 0 0 .75-1.661V8.706c0-1.081-.768-2.015-1.837-2.175a48.114 48.114 0 0 0-3.413-.387m4.5 8.006c-.194.165-.42.295-.673.38A23.978 23.978 0 0 1 12 15.75c-2.648 0-5.195-.429-7.577-1.22a2.016 2.016 0 0 1-.673-.38m0 0A2.18 2.18 0 0 1 3 12.489V8.706c0-1.081.768-2.015 1.837-2.175a48.111 48.111 0 0 1 3.413-.387m7.5 0V5.25A2.25 2.25 0 0 0 13.5 3h-3a2.25 2.25 0 0 0-2.25 2.25v.894m7.5 0a48.667 48.667 0 0 0-7.5 0',
            'contracts.index' => 'M10.125 2.25h-4.5c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125v-9M10.125 2.25h.375a9 9 0 0 1 9 9v.375M10.125 2.25A3.375 3.375 0 0 1 13.5 5.625v1.5c0 .621.504 1.125 1.125 1.125h1.5a3.375 3.375 0 0 1 3.375 3.375M9 15l2.25 2.25L15 12',
            'logistics.assets.index' => 'M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12',
            'counterparties.index' => 'M3.75 21h16.5M4.5 3h15M5.25 3v18m13.5-18v18M9 6.75h1.5m-1.5 3h1.5m-1.5 3h1.5m3-6H15m-1.5 3H15m-1.5 3H15M9 21v-3.375c0-.621.504-1.125 1.125-1.125h3.75c.621 0 1.125.504 1.125 1.125V21',
            'commodities.index' => 'm21 7.5-9-5.25L3 7.5m18 0-9 5.25m9-5.25v9l-9 5.25M3 7.5l9 5.25M3 7.5v9l9 5.25m0-9v9',
            'vessels.index' => 'M12 21a9.004 9.004 0 0 0 8.716-6.747M12 21a9.004 9.004 0 0 1-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 0 1 7.843 4.582M12 3a8.997 8.997 0 0 0-7.843 4.582m15.686 0A11.953 11.953 0 0 1 12 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0 1 21 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0 1 12 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 0 1 3 12c0-1.605.42-3.113 1.157-4.418',
            'ports.index' => 'M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z M19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z',
            'settings.hub' => 'M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z',
        ];
    @endphp

    <div class="lg:flex">
        {{-- Mobile overlay --}}
        <div x-cloak x-show="navOpen" x-transition.opacity class="fixed inset-0 z-30 bg-slate-900/50 backdrop-blur-sm lg:hidden" @click="navOpen = false"></div>

        {{-- Sidebar: off-canvas drawer below lg, fixed column from lg --}}
        <aside
            data-app-shell
            id="app-nav"
            class="fixed inset-y-0 left-0 z-40 flex w-72 max-w-[85vw] -translate-x-full flex-col overflow-y-auto bg-gradient-to-b from-navy-900 to-navy-950 text-slate-300 transition-transform lg:sticky lg:top-0 lg:z-auto lg:h-dvh lg:w-64 lg:shrink-0 lg:translate-x-0"
            :class="{ 'translate-x-0': navOpen, '-translate-x-full': !navOpen }"
        >
            <div class="flex h-16 shrink-0 items-center justify-between px-5">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5">
                    <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-gradient-to-br from-brand-500 to-brass-500 text-sm font-bold text-white shadow-md shadow-brand-900/40" aria-hidden="true">C</span>
                    <span class="text-[15px] font-semibold leading-tight tracking-tight text-white">{{ __('ui.app_name') }}</span>
                </a>
                <button type="button" class="rounded-lg p-2 text-slate-400 hover:bg-white/5 hover:text-white lg:hidden" @click="navOpen = false">
                    <span class="sr-only">{{ __('ui.close_menu') }}</span>
                    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"/></svg>
                </button>
            </div>

            @if ($currentCompany)
                <div class="mx-3 mb-2 rounded-xl border border-white/10 bg-white/5 p-3">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.1em] text-slate-400">{{ __('tenancy.current_company') }}</p>
                    @if ($switchableCompanies->count() > 1)
                        <form method="POST" action="{{ route('companies.switch') }}" class="mt-1.5">
                            @csrf
                            <label for="company-switcher" class="sr-only">{{ __('tenancy.switch_company') }}</label>
                            <select id="company-switcher" name="company" data-autosubmit data-no-select2 class="block w-full rounded-lg border border-white/15 bg-navy-800 px-2 py-2 text-sm text-white">
                                @foreach ($switchableCompanies as $company)
                                    <option value="{{ $company->ulid }}" @selected($company->id === $currentCompany->id)>{{ $company->name }}</option>
                                @endforeach
                            </select>
                            <noscript><x-button variant="secondary" class="mt-2 w-full">{{ __('tenancy.switch_company') }}</x-button></noscript>
                        </form>
                    @else
                        <p class="mt-1 truncate text-sm font-semibold text-white">{{ $currentCompany->name }}</p>
                    @endif
                </div>
            @endif

            <nav aria-label="{{ __('ui.nav.main') }}" class="flex flex-1 flex-col gap-6 px-3 py-3" data-main-nav>
                <ul class="space-y-1">
                    @foreach ($navItems as $item)
                        <li>
                            <a href="{{ route($item['route']) }}" @class($navLink($item['active'])) @if ($item['active']) aria-current="page" @endif>
                                @isset($icons[$item['route']])
                                    <svg class="{{ $iconClass($item['active']) }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons[$item['route']] }}"/></svg>
                                @endisset
                                <span class="truncate">{{ $item['label'] }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>

                @if ($recordItems !== [])
                    <div>
                        <p class="px-3 text-[11px] font-semibold uppercase tracking-[0.1em] text-slate-500">{{ __('ui.nav.records') }}</p>
                        <ul class="mt-2 space-y-1">
                            @foreach ($recordItems as $item)
                                <li>
                                    <a href="{{ route($item['route']) }}" @class($navLink($item['active'])) @if ($item['active']) aria-current="page" @endif>
                                        @isset($icons[$item['route']])
                                            <svg class="{{ $iconClass($item['active']) }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons[$item['route']] }}"/></svg>
                                        @endisset
                                        <span class="truncate">{{ $item['label'] }}</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($settingsVisible ?? false)
                    {{-- Nine configuration screens behind one door; a shipping desk opens them rarely. --}}
                    <ul class="mt-auto space-y-1 border-t border-white/10 pt-4">
                        <li>
                            <a href="{{ route('settings.hub') }}" @class($navLink($settingsActive ?? false)) @if ($settingsActive ?? false) aria-current="page" @endif>
                                <svg class="{{ $iconClass($settingsActive ?? false) }}" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons['settings.hub'] }}"/></svg>
                                <span class="truncate">{{ __('ui.nav.settings') }}</span>
                            </a>
                        </li>
                    </ul>
                @endif
            </nav>
        </aside>

        <div class="min-w-0 flex-1">
            <header data-app-shell class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200/80 bg-white/85 px-4 backdrop-blur-md sm:px-6 lg:px-8">
                <button type="button" class="-ml-2 rounded-lg p-2 text-slate-600 hover:bg-slate-100 lg:hidden" @click="navOpen = true" aria-controls="app-nav" :aria-expanded="navOpen.toString()">
                    <span class="sr-only">{{ __('ui.open_menu') }}</span>
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" d="M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5"/></svg>
                </button>

                @php
                    // The section you are in, shown as its own icon beside the title.
                    $activeRoute = collect([...$navItems, ...$recordItems])->firstWhere('active', true)['route'] ?? (($settingsActive ?? false) ? 'settings.hub' : null);
                @endphp
                <div class="flex min-w-0 flex-1 items-center gap-3" data-page-title>
                    @if ($activeRoute !== null && isset($icons[$activeRoute]))
                        <span class="hidden h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-brand-700 text-white shadow-md shadow-brand-900/20 sm:flex" aria-hidden="true">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icons[$activeRoute] }}"/></svg>
                        </span>
                    @endif
                    <h1 class="min-w-0 truncate text-base font-semibold text-slate-900 sm:text-lg">{{ $title ?? '' }}</h1>
                </div>

                @if ($currentCompany)
                    {{-- A plate or a reference, from any screen. "/" puts the cursor here. --}}
                    <form method="GET" action="{{ route('search') }}" class="relative hidden md:block" x-data @keydown.window.slash.prevent="$refs.q.focus()">
                        <label for="global-search" class="sr-only">{{ __('search.title') }}</label>
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M19 11a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                        <input id="global-search" x-ref="q" name="q" type="search" value="{{ request('q') }}" placeholder="{{ __('search.placeholder') }}"
                               class="w-56 rounded-lg border border-slate-200 bg-slate-50 py-2 pl-9 pr-10 text-sm transition-colors placeholder:text-slate-400 focus:border-brand-500 focus:bg-white focus:outline-none focus:ring-2 focus:ring-brand-500/30 lg:w-72">
                        <kbd class="pointer-events-none absolute right-2.5 top-1/2 -translate-y-1/2 rounded border border-slate-200 bg-white px-1.5 text-[11px] font-medium text-slate-400">/</kbd>
                    </form>
                    <a href="{{ route('search') }}" class="flex min-h-11 min-w-11 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100 md:hidden">
                        <span class="sr-only">{{ __('search.title') }}</span>
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M19 11a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                    </a>
                @endif

                @if ($currentCompany)
                    <a href="{{ route('notifications.index') }}" class="relative flex min-h-11 min-w-11 items-center justify-center rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900" data-notifications-bell>
                        <span class="sr-only">{{ __('notifications.title') }}</span>
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"/></svg>
                        @if (($unreadNotifications ?? 0) > 0)<span class="absolute right-1 top-1 min-w-[18px] rounded-full bg-red-500 px-1.5 text-center text-[10px] font-semibold leading-[18px] text-white ring-2 ring-white" data-unread-count>{{ $unreadNotifications }}</span>@endif
                    </a>
                @endif
                <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                    <button type="button" class="flex min-h-11 items-center gap-2 rounded-lg px-2 text-sm text-slate-700 hover:bg-slate-100" @click="open = !open" :aria-expanded="open.toString()" aria-haspopup="true">
                        <span class="sr-only">{{ __('ui.nav.account_menu') }}</span>
                        <span class="flex h-8 w-8 items-center justify-center rounded-full bg-gradient-to-br from-brand-500 to-brand-700 text-sm font-semibold text-white" aria-hidden="true">{{ mb_strtoupper(mb_substr($layoutUser->name, 0, 1)) }}</span>
                        <span class="hidden max-w-40 truncate font-medium sm:inline">{{ $layoutUser->name }}</span>
                        <svg class="hidden h-4 w-4 text-slate-400 sm:block" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd"/></svg>
                    </button>
                    <div x-cloak x-show="open" x-transition class="absolute right-0 mt-2 w-60 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-lift">
                        <p class="truncate border-b border-slate-100 px-4 py-2.5 text-xs text-slate-500">{{ $layoutUser->email }}</p>
                        <a href="{{ route('account.profile') }}" class="block px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">{{ __('ui.nav.profile') }}</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-50">{{ __('ui.nav.sign_out') }}</button>
                        </form>
                    </div>
                </div>
            </header>

            <main id="content" class="mx-auto w-full max-w-[90rem] space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                <x-flash />
                {{-- Screens inside an operation place the guide under their tabs; every other screen gets it here. --}}
                @unless (request()->attributes->get('screen_guide_rendered'))
                    <x-screen-guide />
                @endunless
                {{ $slot }}
            </main>
        </div>
    </div>
</body>
</html>
