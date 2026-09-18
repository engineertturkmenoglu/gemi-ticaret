<x-layouts.app :title="__('settings.hub.title')">
    <div>
        <h2 class="text-2xl font-semibold text-slate-900">{{ __('settings.hub.title') }}</h2>
        <p class="mt-1 text-sm text-slate-500">{{ __('settings.hub.subtitle') }}</p>
    </div>

    @forelse ($groups as $group => $sections)
        <section class="space-y-3">
            <h3 class="eyebrow">{{ __('settings.groups.'.$group) }}</h3>
            <ul class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($sections as $section)
                    <li>
                        <a href="{{ $section->url }}" data-settings-section="{{ $section->key }}"
                           class="flex h-full flex-col rounded-xl border border-slate-200 bg-white p-4 shadow-sm shadow-slate-900/[0.03] transition-colors hover:border-slate-300">
                            <span class="font-serif text-base font-semibold text-slate-900">{{ $section->label }}</span>
                            <span class="mt-1 text-sm text-slate-500">{{ $section->description }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @empty
        <x-card><p class="text-sm text-slate-500">{{ __('settings.hub.empty') }}</p></x-card>
    @endforelse
</x-layouts.app>
