<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Membership\Actions\ChangeMemberRoles;
use App\Domain\Membership\Actions\ChangeMembershipStatus;
use App\Domain\Membership\Exceptions\MembershipRuleViolation;
use App\Domain\Membership\Services\MembershipAuthority;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateMemberRolesRequest;
use App\Models\CompanyInvitation;
use App\Models\CompanyMembership;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

final class MemberController extends Controller
{
    public function index(Request $request, TenantContext $tenant, MembershipAuthority $authority): View
    {
        Gate::authorize('viewAny', CompanyMembership::class);

        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(MembershipStatus::class)],
        ]);
        $search = $filters['q'] ?? null;

        $members = CompanyMembership::query()
            ->with('user:id,ulid,name,email')
            ->when($filters['status'] ?? null, fn ($q, string $status) => $q->where('status', $status))
            ->when($search, fn ($q, string $term) => $q->whereHas('user', fn ($u) => $u
                ->where('name', 'like', '%'.addcslashes($term, '%_\\').'%')
                ->orWhere('email', 'like', '%'.addcslashes($term, '%_\\').'%')))
            ->orderBy('status')
            ->orderBy('joined_at')
            ->orderBy('id')
            ->cursorPaginate(25)
            ->withQueryString();

        $companyId = $tenant->requireCompanyId();

        /** @var array<int, list<string>> $roleNames user_id => role display names */
        $roleNames = [];
        $assignments = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('model_has_roles.company_id', $companyId)
            ->where('model_has_roles.model_type', (new User)->getMorphClass())
            ->whereIn('model_has_roles.model_id', $members->getCollection()->pluck('user_id'))
            ->get(['model_has_roles.model_id', 'roles.id']);
        $roles = Role::query()->visibleToTenant()->whereIn('id', $assignments->pluck('id')->unique())->get()->keyBy('id');
        foreach ($assignments as $assignment) {
            $role = $roles->get($assignment->id);
            if ($role instanceof Role) {
                $roleNames[(int) $assignment->model_id][] = $role->displayName();
            }
        }

        // The members this person may change, by the same rule the edit screen enforces. Each is read on its
        // own so its permissions load for that one user, never lazily across the whole page.
        /** @var User $actor */
        $actor = $request->user();
        $editable = $actor->can(Permission::UsersManage->value)
            ? $members->getCollection()
                ->filter(fn (CompanyMembership $member): bool => $authority->canManage($actor, User::query()->findOrFail($member->user_id), $tenant->requireCompany()))
                ->pluck('id')->all()
            : [];

        return view('settings.members.index', [
            'members' => $members,
            'editableIds' => $editable,
            'roleNames' => $roleNames,
            'filters' => $filters,
            'invitations' => $request->user()?->can('create', CompanyInvitation::class)
                ? CompanyInvitation::query()->pending()->with('invitedBy:id,name')->latest('id')->limit(50)->get()
                : collect(),
        ]);
    }

    public function edit(CompanyMembership $member, Request $request, MembershipAuthority $authority, TenantContext $tenant): View
    {
        Gate::authorize('update', $member);

        /** @var User $actor */
        $actor = $request->user();
        $company = $tenant->requireCompany();
        $held = $authority->permissionsOf($actor, $company);

        $roles = Role::query()->visibleToTenant()->with('permissions:id,name')->orderByDesc('is_system')->orderBy('id')->get();
        $member->loadMissing('user');
        $member->user->unsetRelation('roles');

        return view('settings.members.edit', [
            'member' => $member,
            'roles' => $roles,
            'assigned' => $tenant->runForCompany($company, fn () => $member->user->roles()->pluck('roles.ulid')->all()),
            'grantable' => $roles->filter(fn (Role $r): bool => array_diff($r->permissions->pluck('name')->all(), $held) === [])->pluck('ulid')->all(),
            'isSelf' => $member->user_id === $actor->id,
        ]);
    }

    public function updateRoles(UpdateMemberRolesRequest $request, CompanyMembership $member, ChangeMemberRoles $change): RedirectResponse
    {
        return $this->attempt(fn () => $change($this->actor($request), $member, $request->roleUlids()), $member, 'members.flash.roles_updated');
    }

    public function suspend(Request $request, CompanyMembership $member, ChangeMembershipStatus $change): RedirectResponse
    {
        Gate::authorize('update', $member);

        return $this->attempt(fn () => $change($this->actor($request), $member, MembershipStatus::Suspended), $member, 'members.flash.suspended');
    }

    public function reactivate(Request $request, CompanyMembership $member, ChangeMembershipStatus $change): RedirectResponse
    {
        Gate::authorize('update', $member);

        return $this->attempt(fn () => $change($this->actor($request), $member, MembershipStatus::Active), $member, 'members.flash.reactivated');
    }

    private function attempt(callable $change, CompanyMembership $member, string $flash): RedirectResponse
    {
        try {
            $change();
        } catch (MembershipRuleViolation $e) {
            return redirect()->route('settings.members.edit', $member)->withErrors(['member' => __($e->translationKey)]);
        }

        return redirect()->route('settings.members.edit', $member)->with('status', __($flash));
    }

    private function actor(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
