@php
    $status = session('status');
    $message = is_string($status) && \Illuminate\Support\Facades\Lang::has('account.status.'.$status)
        ? __('account.status.'.$status)
        : $status;
@endphp

@if (is_string($message) && $message !== '')
    <div role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800 shadow-sm shadow-emerald-900/[0.03]">
        {{ $message }}
    </div>
@endif
