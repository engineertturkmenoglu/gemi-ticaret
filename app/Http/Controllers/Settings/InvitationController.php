<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Domain\Membership\Actions\InviteMember;
use App\Domain\Membership\Actions\RevokeInvitation;
use App\Domain\Membership\Exceptions\MembershipRuleViolation;
use App\Domain\Membership\Services\MembershipAuthority;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\InviteMemberRequest;
use App\Models\CompanyInvitation;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class InvitationController extends Controller
{
    public function create(Request $request, MembershipAuthority $authority, TenantContext $tenant): View
    {
        Gate::authorize('create', CompanyInvitation::class);

        /** @var User $actor */
        $actor = $request->user();
        $held = $authority->permissionsOf($actor, $tenant->requireCompany());

        $roles = Role::query()->visibleToTenant()->with('permissions:id,name')->orderByDesc('is_system')->orderBy('id')->get()
            ->filter(fn (Role $r): bool => array_diff($r->permissions->pluck('name')->all(), $held) === [])
            ->values();

        return view('settings.members.invite', ['roles' => $roles]);
    }

    public function store(InviteMemberRequest $request, InviteMember $invite): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        try {
            $invitation = $invite($actor, $request->string('email')->toString(), $request->roleUlids());
        } catch (MembershipRuleViolation $e) {
            return back()->withInput()->withErrors(['email' => __($e->translationKey)]);
        }

        return redirect()->route('settings.members.index')->with('status', __('members.flash.invited', ['email' => $invitation->email]));
    }

    public function destroy(Request $request, CompanyInvitation $invitation, RevokeInvitation $revoke): RedirectResponse
    {
        Gate::authorize('delete', $invitation);

        /** @var User $actor */
        $actor = $request->user();
        $revoke($actor, $invitation);

        return redirect()->route('settings.members.index')->with('status', __('members.flash.revoked'));
    }
}
