<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Identity\Exceptions\RoleInUse;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Spatie\Permission\PermissionRegistrar;

final readonly class DeleteCustomRole
{
    public function __construct(
        private ConnectionInterface $db,
        private TenantContext $tenant,
        private AuditLogger $audit,
        private PermissionRegistrar $registrar,
    ) {}

    /**
     * @throws RoleInUse when members still hold the role (reassign them first)
     */
    public function __invoke(User $actor, Role $role): void
    {
        $company = $this->tenant->requireCompany();

        if (! $role->isEditableBy($company)) {
            throw new AuthorizationException('System roles and other companies\' roles cannot be deleted.');
        }

        $this->db->transaction(function () use ($actor, $role, $company): void {
            $members = $this->db->table('model_has_roles')
                ->where('role_id', $role->id)
                ->where('company_id', $company->id)
                ->lockForUpdate()
                ->count();

            if ($members > 0) {
                throw new RoleInUse($members);
            }

            $this->audit->record(AuditEvent::RoleDeleted, $role, old: [
                'name' => $role->name,
                'description' => $role->description,
                'permissions' => $role->permissions()->pluck('name')->sort()->values()->all(),
            ], actor: $actor);

            $role->delete();
        });

        $this->registrar->forgetCachedPermissions();
    }
}
