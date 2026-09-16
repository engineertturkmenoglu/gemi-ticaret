<nav class="flex rounded-lg border border-slate-200 bg-white p-1 text-sm sm:w-fit" aria-label="{{ __('logistics.title') }}">
    @foreach (['assets' => 'logistics.assets.index', 'drivers' => 'logistics.drivers.index', 'carrier_rates' => 'logistics.carrier-rates.index'] as $tab => $route)
        <a href="{{ route($route) }}" @class([
            'flex min-h-11 flex-1 items-center justify-center rounded-md px-4',
            'bg-brand-600 font-semibold text-white' => $active === $tab,
            'text-slate-600 hover:bg-slate-100' => $active !== $tab,
        ]) @if ($active === $tab) aria-current="page" @endif>{{ __('logistics.tabs.'.$tab) }}</a>
    @endforeach
</nav>
