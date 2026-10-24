<x-layouts.app :title="__('notifications.title')">
    <div class="flex items-center justify-between gap-2">
        <p class="text-sm text-slate-600">{{ __('notifications.subtitle') }}</p>
        <form method="POST" action="{{ route('notifications.read') }}">
            @csrf
            <x-button variant="secondary">{{ __('notifications.mark_all_read') }}</x-button>
        </form>
    </div>

    @if ($notifications->isEmpty())
        <x-card><p class="text-sm text-slate-500">{{ __('notifications.none') }}</p></x-card>
    @else
        <ul class="space-y-2">
            @foreach ($notifications as $notification)
                @php
                    $data = $notification->data;
                @endphp
                <li @class(['rounded-xl border bg-white p-3 shadow-sm', 'border-brand-300' => $notification->read_at === null, 'border-slate-200' => $notification->read_at !== null]) data-notification="{{ $data['kind'] ?? 'other' }}" data-unread="{{ $notification->read_at === null ? '1' : '0' }}">
                    @if (($data['kind'] ?? null) === 'claim_time_bar')
                        <a href="{{ $data['url'] }}" class="font-semibold text-brand-700 hover:underline">{{ ($data['days_left'] ?? 0) < 0 ? __('notifications.time_bar_missed', $data) : __('notifications.time_bar_approaching', $data) }}</a>
                        <p class="text-sm text-slate-600">{{ $data['title'] }}</p>
                    @endif
                    <p class="text-xs text-slate-500">{{ app(App\Domain\Time\Services\DisplayTime::class)->format($notification->created_at) }}</p>
                </li>
            @endforeach
        </ul>
        {{ $notifications->links() }}
    @endif
</x-layouts.app>
