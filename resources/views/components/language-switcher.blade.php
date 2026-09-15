@inject('supportedLocales', 'App\Domain\Localization\Services\SupportedLocales')

<nav aria-label="{{ __('ui.language') }}" class="flex items-center justify-center gap-3 text-sm">
    @foreach ($supportedLocales->options() as $code => $native)
        @if ($code === app()->getLocale())
            <span class="font-semibold text-slate-900" aria-current="true">{{ $native }}</span>
        @else
            <a href="{{ route('locale.switch', $code) }}" hreflang="{{ $code }}" lang="{{ $code }}" class="text-slate-500 hover:text-slate-900">{{ $native }}</a>
        @endif
    @endforeach
</nav>
