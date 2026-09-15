<?php

declare(strict_types=1);

namespace App\Domain\Membership\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Membership\Exceptions\MembershipRuleViolation;
use App\Domain\Membership\Services\MembershipAuthority;
use App\Models\CompanyMembership;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;
use Spatie\Permission\PermissionRegistrar;

final readonly class ChangeMemberRoles
{
    public function __construct(
        private ConnectionInterface $db,
        private TenantContext $tenant,
        private MembershipAuthority $authority,
        private AuditLogger $audit,
        private PermissionRegistrar $registrar,
    ) {}

    /**
     * @param  list<string>  $roleUlids
     */
    public function __invoke(User $actor, CompanyMembership $membership, array $roleUlids): void
    {
        $company = $this->tenant->requireCompany();
        $member = $membership->loadMissing('user')->user;

        $this->authority->assertCanManage($actor, $member, $company);

        $roles = Role::query()->visibleToTenant()->whereIn('ulid', $roleUlids)->with('permissions')->get();
        if ($roles->count() !== count(array_unique($roleUlids)) || $roles->isEmpty()) {
            throw MembershipRuleViolation::roleNotGrantable();
        }
        $this->authority->assertRolesGrantable($actor, $roles, $company);

        $this->db->transaction(function () use ($actor, $membership, $member, $roles, $company): void {
            $member->unsetRelation('roles');
            /** @var list<string> $before */
            $before = $member->roles()->pluck('name')->sort()->values()->all();

            $member->syncRoles($roles);
            $member->unsetRelation('roles')->unsetRelation('permissions');
            $this->registrar->forgetCachedPermissions();

            $this->authority->assertAdministrationRetained($company);

            /** @var list<string> $after */
            $after = $roles->pluck('name')->sort()->values()->all();

            if ($before !== $after) {
                $this->audit->record(AuditEvent::MemberRolesChanged, $membership, ['roles' => $before], ['roles' => $after], metadata: ['member' => $member->email], actor: $actor);
            }
        });
    }
}
