<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditChainVerifier;
use App\Http\Controllers\Controller;
use App\Models\AuditChainHead;
use App\Models\AuditLog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class AuditLogController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('viewAny', AuditLog::class);

        $validated = $request->validate([
            'event' => ['nullable', Rule::enum(AuditEvent::class)],
        ]);

        $entries = AuditLog::query()
            ->with('actor:id,name')
            ->when($validated['event'] ?? null, fn ($query, string $event) => $query->where('event', $event))
            ->orderByDesc('sequence')
            ->orderByDesc('id')
            ->cursorPaginate(25)
            ->withQueryString();

        return view('settings.audit.index', [
            'entries' => $entries,
            'events' => AuditEvent::cases(),
            'selectedEvent' => $validated['event'] ?? null,
        ]);
    }

    public function verify(TenantContext $tenant, AuditChainVerifier $verifier): RedirectResponse
    {
        Gate::authorize('viewAny', AuditLog::class);

        $result = $verifier->verifyChain(AuditChainHead::keyFor($tenant->requireCompanyId()));

        return redirect()->route('settings.audit.index')->with(
            $result->valid ? 'status' : 'chain_error',
            $result->valid
                ? __('audit.chain.valid', ['count' => $result->checkedEntries])
                : __('audit.chain.broken', ['sequence' => $result->brokenAtSequence, 'problem' => $result->problem]),
        );
    }
}
