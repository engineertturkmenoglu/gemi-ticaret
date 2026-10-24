@inject('supportedLocales', 'App\Domain\Localization\Services\SupportedLocales')
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ $supportedLocales->direction(app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ isset($title) ? $title.' · ' : '' }}{{ __('ui.app_name') }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-dvh bg-gradient-to-b from-brand-50/70 via-canvas to-canvas">
    <main class="mx-auto flex min-h-dvh w-full max-w-md flex-col justify-center px-4 py-8 sm:px-6">
        <div class="mb-6 flex flex-col items-center text-center">
            <span class="mb-3 flex h-11 w-11 items-center justify-center rounded-xl bg-gradient-to-br from-brand-500 to-brass-500 text-lg font-bold text-white shadow-md shadow-brand-900/30" aria-hidden="true">C</span>
            <p class="text-xl font-semibold tracking-tight text-slate-900">{{ __('ui.app_name') }}</p>
            <p class="text-sm text-slate-500">{{ __('ui.tagline') }}</p>
        </div>

        <div class="surface p-6 sm:p-8">
            @isset($title)
                <h1 class="text-xl font-semibold text-slate-900">{{ $title }}</h1>
            @endisset
            <div class="mt-4 space-y-4">
                <x-flash />
                {{ $slot }}
            </div>
        </div>

        <div class="mt-6">
            <x-language-switcher />
        </div>
    </main>
</body>
</html>
