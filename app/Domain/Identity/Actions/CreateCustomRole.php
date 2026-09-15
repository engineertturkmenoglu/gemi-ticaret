<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Identity\DTOs\CustomRoleData;
use App\Domain\Identity\Services\PermissionGrantPolicy;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;
use Spatie\Permission\PermissionRegistrar;

final readonly class CreateCustomRole
{
    public function __construct(
        private ConnectionInterface $db,
        private TenantContext $tenant,
        private PermissionGrantPolicy $grants,
        private AuditLogger $audit,
        private PermissionRegistrar $registrar,
    ) {}

    public function __invoke(User $actor, CustomRoleData $data): Role
    {
        $permissions = $this->grants->resolve($actor, $data->permissions);
        $companyId = $this->tenant->requireCompanyId(Role::class);

        $role = $this->db->transaction(function () use ($actor, $data, $permissions, $companyId): Role {
            $role = new Role(['name' => $data->name, 'description' => $data->description, 'guard_name' => 'web']);
            $role->forceFill(['company_id' => $companyId, 'is_system' => false])->save();
            $role->syncPermissions($permissions);

            $this->audit->record(AuditEvent::RoleCreated, $role, new: [
                'name' => $role->name,
                'description' => $role->description,
                'permissions' => $permissions,
            ], actor: $actor);

            return $role;
        });

        $this->registrar->forgetCachedPermissions();

        return $role;
    }
}
