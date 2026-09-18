<x-layouts.app :title="__('search.title')">
    <div>
        <h2 class="text-2xl font-semibold text-slate-900">{{ __('search.title') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('search.subtitle') }}</p>
    </div>

    <form method="GET" action="{{ route('search') }}" class="flex gap-2">
        <div class="flex-1">
            <x-input id="search-term" name="q" type="search" :label="__('search.field')" :value="$term" autofocus />
        </div>
        <x-button class="self-end">{{ __('search.submit') }}</x-button>
    </form>

    @if ($tooShort)
        <x-card><p class="text-sm text-slate-500">{{ __('search.hint') }}</p></x-card>
    @elseif ($results === [])
        <x-card><p class="text-sm text-slate-500" data-search-empty>{{ __('search.empty', ['term' => $term]) }}</p></x-card>
    @else
        <div class="grid gap-6 lg:grid-cols-2">
            @foreach ($results as $type => $hits)
                <x-card :title="__('search.types.'.$type)">
                    <ul class="divide-y divide-slate-100" data-search-group="{{ $type }}">
                        @foreach ($hits as $hit)
                            <li>
                                <a href="{{ $hit->url }}" class="flex min-h-11 flex-col justify-center py-2 hover:bg-slate-50">
                                    <span class="font-medium text-slate-900">{{ $hit->title }}</span>
                                    @if ($hit->subtitle !== '')<span class="text-sm text-slate-500">{{ $hit->subtitle }}</span>@endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endforeach
        </div>
    @endif
</x-layouts.app>
