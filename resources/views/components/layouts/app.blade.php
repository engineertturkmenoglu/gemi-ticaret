<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $textDirection }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#0e1a22">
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
        // a brass rule on the left and a lighter ground, never a colour swap that shouts.
        $navLink = fn (bool $active): array => [
            'relative flex min-h-11 items-center rounded-lg pl-4 pr-3 text-sm transition-colors',
            'before:absolute before:inset-y-1.5 before:left-0 before:w-0.5 before:rounded-full',
            'bg-slate-800 font-semibold text-white before:bg-brass-500' => $active,
            'font-medium text-slate-300 hover:bg-slate-800/60 hover:text-white before:bg-transparent' => ! $active,
        ];
    @endphp

    <div class="lg:flex">
        {{-- Mobile overlay --}}
        <div x-cloak x-show="navOpen" x-transition.opacity class="fixed inset-0 z-30 bg-slate-900/50 lg:hidden" @click="navOpen = false"></div>

        {{-- Sidebar: off-canvas drawer below lg, static column from lg --}}
        <aside
            data-app-shell
            id="app-nav"
            class="fixed inset-y-0 left-0 z-40 w-72 max-w-[85vw] -translate-x-full overflow-y-auto bg-slate-900 text-slate-300 transition-transform lg:static lg:z-auto lg:min-h-dvh lg:w-64 lg:translate-x-0"
            :class="{ 'translate-x-0': navOpen, '-translate-x-full': !navOpen }"
        >
            <div class="flex h-16 items-center justify-between border-b border-white/10 px-4">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5">
                    <span class="flex h-8 w-8 items-center justify-center rounded-md bg-brass-500/15 font-serif text-base font-semibold text-brass-300" aria-hidden="true">C</span>
                    <span class="font-serif text-base font-semibold leading-tight tracking-tight text-white">{{ __('ui.app_name') }}</span>
                </a>
                <button type="button" class="rounded p-2 text-slate-400 hover:text-white lg:hidden" @click="navOpen = false">
                    <span class="sr-only">{{ __('ui.close_menu') }}</span>
                    <svg class="h-5 w-5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M6.28 5.22a.75.75 0 0 0-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 1 0 1.06 1.06L10 11.06l3.72 3.72a.75.75 0 1 0 1.06-1.06L11.06 10l3.72-3.72a.75.75 0 0 0-1.06-1.06L10 8.94 6.28 5.22Z"/></svg>
                </button>
            </div>

            @if ($currentCompany)
                <div class="border-b border-white/10 p-4">
                    <p class="text-[11px] font-semibold uppercase tracking-[0.12em] text-brass-300">{{ __('tenancy.current_company') }}</p>
                    @if ($switchableCompanies->count() > 1)
                        <form method="POST" action="{{ route('companies.switch') }}" class="mt-2">
                            @csrf
                            <label for="company-switcher" class="sr-only">{{ __('tenancy.switch_company') }}</label>
                            <select id="company-switcher" name="company" onchange="this.form.requestSubmit()" class="block w-full rounded-lg border border-white/15 bg-slate-800 px-2 py-2 text-sm text-white">
                                @foreach ($switchableCompanies as $company)
                                    <option value="{{ $company->ulid }}" @selected($company->id === $currentCompany->id)>{{ $company->name }}</option>
                                @endforeach
                            </select>
                            <noscript><x-button variant="secondary" class="mt-2 w-full">{{ __('tenancy.switch_company') }}</x-button></noscript>
                        </form>
                    @else
                        <p class="mt-1.5 truncate font-serif text-base font-semibold text-white">{{ $currentCompany->name }}</p>
                    @endif
                </div>
            @endif

            <nav aria-label="{{ __('ui.nav.main') }}" class="space-y-6 p-3">
                <ul class="space-y-0.5">
                    @foreach ($navItems as $item)
                        <li>
                            <a href="{{ route($item['route']) }}" @class($navLink($item['active'])) @if ($item['active']) aria-current="page" @endif>{{ $item['label'] }}</a>
                        </li>
                    @endforeach
                </ul>

                @if ($recordItems !== [])
                    <div>
                        <p class="px-4 text-[11px] font-semibold uppercase tracking-[0.12em] text-slate-500">{{ __('ui.nav.records') }}</p>
                        <ul class="mt-2 space-y-0.5">
                            @foreach ($recordItems as $item)
                                <li>
                                    <a href="{{ route($item['route']) }}" @class($navLink($item['active'])) @if ($item['active']) aria-current="page" @endif>{{ $item['label'] }}</a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                @if ($settingsVisible ?? false)
                    {{-- Nine configuration screens behind one door; a shipping desk opens them rarely. --}}
                    <ul class="space-y-0.5 border-t border-white/10 pt-4">
                        <li><a href="{{ route('settings.hub') }}" @class($navLink($settingsActive ?? false)) @if ($settingsActive ?? false) aria-current="page" @endif>{{ __('ui.nav.settings') }}</a></li>
                    </ul>
                @endif
            </nav>
        </aside>

        <div class="min-w-0 flex-1">
            <header data-app-shell class="sticky top-0 z-20 flex h-16 items-center gap-3 border-b border-slate-200 bg-slate-50/90 px-4 backdrop-blur sm:px-6">
                <button type="button" class="-ml-2 rounded p-2 text-slate-600 hover:bg-slate-100 lg:hidden" @click="navOpen = true" aria-controls="app-nav" :aria-expanded="navOpen.toString()">
                    <span class="sr-only">{{ __('ui.open_menu') }}</span>
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" d="M3.75 6.75h16.5M3.75 12h16.5M3.75 17.25h16.5"/></svg>
                </button>

                <h1 class="min-w-0 flex-1 truncate text-lg font-semibold text-slate-900">{{ $title ?? '' }}</h1>

                @if ($currentCompany)
                    {{-- A plate or a reference, from any screen. "/" puts the cursor here. --}}
                    <form method="GET" action="{{ route('search') }}" class="hidden md:block" x-data @keydown.window.slash.prevent="$refs.q.focus()">
                        <label for="global-search" class="sr-only">{{ __('search.title') }}</label>
                        <input id="global-search" x-ref="q" name="q" type="search" value="{{ request('q') }}" placeholder="{{ __('search.placeholder') }}"
                               class="w-48 rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm shadow-sm shadow-slate-900/[0.03] focus:border-brand-500 focus:outline-none focus:ring-2 focus:ring-brand-500/30 lg:w-64">
                    </form>
                    <a href="{{ route('search') }}" class="flex min-h-11 min-w-11 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100 md:hidden">
                        <span class="sr-only">{{ __('search.title') }}</span>
                        <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M19 11a8 8 0 1 1-16 0 8 8 0 0 1 16 0Z"/></svg>
                    </a>
                @endif

                @if ($currentCompany)
                    <a href="{{ route('notifications.index') }}" class="relative flex min-h-11 min-w-11 items-center justify-center rounded-lg text-slate-600 hover:bg-slate-100 hover:text-slate-900" data-notifications-bell>
                        <span class="sr-only">{{ __('notifications.title') }}</span>
                        <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 0 0 5.454-1.31A8.967 8.967 0 0 1 18 9.75V9A6 6 0 0 0 6 9v.75a8.967 8.967 0 0 1-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 0 1-5.714 0m5.714 0a3 3 0 1 1-5.714 0"/></svg>
                        @if (($unreadNotifications ?? 0) > 0)<span class="absolute right-1 top-1 rounded-full bg-red-600 px-1.5 text-[10px] font-semibold text-white" data-unread-count>{{ $unreadNotifications }}</span>@endif
                    </a>
                @endif
                <div class="relative" x-data="{ open: false }" @click.outside="open = false">
                    <button type="button" class="flex min-h-11 items-center gap-2 rounded-lg px-2 text-sm text-slate-700 hover:bg-slate-100" @click="open = !open" :aria-expanded="open.toString()" aria-haspopup="true">
                        <span class="sr-only">{{ __('ui.nav.account_menu') }}</span>
                        <span class="flex h-8 w-8 items-center justify-center rounded-full bg-slate-900 font-serif text-sm font-semibold text-brass-300" aria-hidden="true">{{ mb_strtoupper(mb_substr($layoutUser->name, 0, 1)) }}</span>
                        <span class="hidden max-w-40 truncate sm:inline">{{ $layoutUser->name }}</span>
                    </button>
                    <div x-cloak x-show="open" x-transition class="absolute right-0 mt-2 w-56 overflow-hidden rounded-xl border border-slate-200 bg-white py-1 shadow-lg shadow-slate-900/5">
                        <p class="truncate px-4 py-2 text-xs text-slate-500">{{ $layoutUser->email }}</p>
                        <a href="{{ route('account.profile') }}" class="block px-4 py-2 text-sm text-slate-700 hover:bg-slate-50">{{ __('ui.nav.profile') }}</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block w-full px-4 py-2 text-left text-sm text-slate-700 hover:bg-slate-50">{{ __('ui.nav.sign_out') }}</button>
                        </form>
                    </div>
                </div>
            </header>

            <main id="content" class="mx-auto w-full max-w-7xl space-y-6 px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
                <x-flash />
                {{ $slot }}
            </main>
        </div>
    </div>
</body>
</html>
