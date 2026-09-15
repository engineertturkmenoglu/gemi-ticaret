<?php

declare(strict_types=1);

namespace App\Domain\Membership\Services;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Membership\Exceptions\MembershipRuleViolation;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;

/**
 * Who may change whose membership, expressed purely in permissions (never role names):
 *
 *  - an actor may only manage members whose permissions are a subset of their own;
 *  - an actor may only grant roles whose permissions are a subset of their own;
 *  - at least one active member must always hold every administration permission.
 */
final readonly class MembershipAuthority
{
    public function __construct(
        private TenantContext $tenant,
        private ConnectionInterface $db,
    ) {}

    /**
     * @return list<string>
     */
    public function permissionsOf(User $user, Company $company): array
    {
        return $this->tenant->runForCompany($company, function () use ($user): array {
            $user->unsetRelation('roles')->unsetRelation('permissions');
            /** @var list<string> $names */
            $names = $user->getAllPermissions()->pluck('name')->all();
            $user->unsetRelation('roles')->unsetRelation('permissions');

            return $names;
        });
    }

    public function canManage(User $actor, User $target, Company $company): bool
    {
        return array_diff($this->permissionsOf($target, $company), $this->permissionsOf($actor, $company)) === [];
    }

    public function assertCanManage(User $actor, User $target, Company $company): void
    {
        if (! $this->canManage($actor, $target, $company)) {
            throw MembershipRuleViolation::memberOutranksActor();
        }
    }

    /**
     * @param  iterable<Role>  $roles
     */
    public function assertRolesGrantable(User $actor, iterable $roles, Company $company): void
    {
        $held = $this->permissionsOf($actor, $company);

        foreach ($roles as $role) {
            if ($role->company_id !== null && $role->company_id !== $company->id) {
                throw MembershipRuleViolation::roleNotGrantable();
            }

            if (array_diff($role->permissions->pluck('name')->all(), $held) !== []) {
                throw MembershipRuleViolation::roleNotGrantable();
            }
        }
    }

    /**
     * Call inside the transaction, after applying the change and before commit.
     */
    public function assertAdministrationRetained(Company $company): void
    {
        $required = array_map(static fn (Permission $p): string => $p->value, Permission::administration());

        $administrators = $this->db->table('model_has_roles as mhr')
            ->join('role_has_permissions as rhp', 'rhp.role_id', '=', 'mhr.role_id')
            ->join('permissions as p', 'p.id', '=', 'rhp.permission_id')
            ->join('company_memberships as cm', function ($join): void {
                $join->on('cm.user_id', '=', 'mhr.model_id')->on('cm.company_id', '=', 'mhr.company_id');
            })
            ->where('mhr.company_id', $company->id)
            ->where('mhr.model_type', (new User)->getMorphClass())
            ->where('cm.status', MembershipStatus::Active->value)
            ->whereIn('p.name', $required)
            ->groupBy('mhr.model_id')
            ->havingRaw('count(distinct p.name) = ?', [count($required)])
            ->select('mhr.model_id')
            ->get();

        if ($administrators->isEmpty()) {
            throw MembershipRuleViolation::administrationWouldBeLost();
        }
    }
}
