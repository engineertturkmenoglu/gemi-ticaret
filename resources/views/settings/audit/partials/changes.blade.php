@php
    $keys = array_unique(array_merge(array_keys($entry->old_values ?? []), array_keys($entry->new_values ?? [])));
    $show = static fn (mixed $v): string => is_array($v) ? implode(', ', array_map(static fn ($i) => is_scalar($i) ? (string) $i : json_encode($i), $v)) : (is_bool($v) ? ($v ? 'true' : 'false') : (string) ($v ?? '—'));
@endphp

@if ($keys !== [])
    <details class="mt-2 text-xs md:mt-0">
        <summary class="cursor-pointer text-brand-600">{{ __('audit.changes') }} ({{ count($keys) }})</summary>
        <dl class="mt-2 space-y-2">
            @foreach ($keys as $key)
                <div>
                    <dt class="font-mono text-slate-500">{{ $key }}</dt>
                    <dd class="break-words text-slate-700">
                        @if (array_key_exists($key, $entry->old_values ?? []))
                            <span class="text-red-700 line-through">{{ $show($entry->old_values[$key]) }}</span>
                        @endif
                        @if (array_key_exists($key, $entry->new_values ?? []))
                            <span class="text-emerald-700">{{ $show($entry->new_values[$key]) }}</span>
                        @endif
                    </dd>
                </div>
            @endforeach
        </dl>
    </details>
@endif
@if ($entry->reason)
    <p class="mt-1 text-xs text-slate-600">{{ __('audit.reason') }}: {{ $entry->reason }}</p>
@endif
