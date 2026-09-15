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
<body class="min-h-dvh">
    <main class="mx-auto flex min-h-dvh w-full max-w-md flex-col justify-center px-4 py-8 sm:px-6">
        <div class="mb-6 text-center">
            <p class="text-lg font-bold tracking-tight text-brand-700">{{ __('ui.app_name') }}</p>
            <p class="text-sm text-slate-500">{{ __('ui.tagline') }}</p>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-8">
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
