<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Domain\Identity\Actions\CreateCustomRole;
use App\Domain\Identity\Actions\DeleteCustomRole;
use App\Domain\Identity\Actions\UpdateCustomRole;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Exceptions\RoleInUse;
use App\Domain\Identity\Services\PermissionGrantPolicy;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\CustomRoleRequest;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

final class RoleController extends Controller
{
    public function index(TenantContext $tenant): View
    {
        Gate::authorize('viewAny', Role::class);

        $companyId = $tenant->requireCompanyId(Role::class);

        $roles = Role::query()
            ->visibleToTenant()
            ->withCount('permissions')
            ->orderByDesc('is_system')
            ->orderBy('id')
            ->get();

        /** @var array<int, int> $memberCounts */
        $memberCounts = DB::table('model_has_roles')
            ->where('company_id', $companyId)
            ->whereIn('role_id', $roles->modelKeys())
            ->groupBy('role_id')
            ->selectRaw('role_id, count(*) as members')
            ->pluck('members', 'role_id')
            ->all();

        return view('settings.roles.index', [
            'systemRoles' => $roles->where('is_system', true)->values(),
            'customRoles' => $roles->where('is_system', false)->values(),
            'memberCounts' => $memberCounts,
        ]);
    }

    public function create(Request $request, PermissionGrantPolicy $grants): View
    {
        Gate::authorize('create', Role::class);

        return view('settings.roles.form', [
            'role' => null,
            'assigned' => [],
            'grantable' => $grants->grantable($this->user($request)),
            'groups' => Permission::grouped(),
        ]);
    }

    public function store(CustomRoleRequest $request, CreateCustomRole $create): RedirectResponse
    {
        $role = $create($this->user($request), $request->toData());

        return redirect()->route('settings.roles.show', $role)->with('status', __('roles.flash.created'));
    }

    public function show(Role $role, Request $request): View
    {
        Gate::authorize('view', $role);

        return view('settings.roles.show', [
            'role' => $role,
            'assigned' => $role->permissions()->pluck('name')->all(),
            'groups' => Permission::grouped(),
            'canEdit' => $this->user($request)->can('update', $role),
        ]);
    }

    public function edit(Role $role, Request $request, PermissionGrantPolicy $grants): View
    {
        Gate::authorize('update', $role);

        return view('settings.roles.form', [
            'role' => $role,
            'assigned' => $role->permissions()->pluck('name')->all(),
            'grantable' => $grants->grantable($this->user($request)),
            'groups' => Permission::grouped(),
        ]);
    }

    public function update(CustomRoleRequest $request, Role $role, UpdateCustomRole $update): RedirectResponse
    {
        $update($this->user($request), $role, $request->toData());

        return redirect()->route('settings.roles.show', $role)->with('status', __('roles.flash.updated'));
    }

    public function destroy(Request $request, Role $role, DeleteCustomRole $delete): RedirectResponse
    {
        Gate::authorize('delete', $role);

        try {
            $delete($this->user($request), $role);
        } catch (RoleInUse $e) {
            return back()->withErrors(['role' => trans_choice('roles.errors.in_use', $e->members, ['count' => $e->members])]);
        }

        return redirect()->route('settings.roles.index')->with('status', __('roles.flash.deleted'));
    }

    private function user(Request $request): User
    {
        /** @var User */
        return $request->user();
    }
}
