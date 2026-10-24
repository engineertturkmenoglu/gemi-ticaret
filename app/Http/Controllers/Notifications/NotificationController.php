<?php

declare(strict_types=1);

namespace App\Http\Controllers\Notifications;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The signed-in user's notifications for the current company.
 */
final class NotificationController extends Controller
{
    public function index(Request $request, TenantContext $tenant): View
    {
        /** @var User $user */
        $user = $request->user();

        return view('notifications.index', [
            'notifications' => $user->notifications()->where('company_id', $tenant->requireCompanyId())->latest()->orderByDesc('id')->cursorPaginate(30),
        ]);
    }

    public function markAllRead(Request $request, TenantContext $tenant): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $user->unreadNotifications()->where('company_id', $tenant->requireCompanyId())->update(['read_at' => now()]);

        return redirect()->route('notifications.index');
    }
}
