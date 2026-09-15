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
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\ConnectionInterface;
use Spatie\Permission\PermissionRegistrar;

final readonly class UpdateCustomRole
{
    public function __construct(
        private ConnectionInterface $db,
        private TenantContext $tenant,
        private PermissionGrantPolicy $grants,
        private AuditLogger $audit,
        private PermissionRegistrar $registrar,
    ) {}

    public function __invoke(User $actor, Role $role, CustomRoleData $data): Role
    {
        if (! $role->isEditableBy($this->tenant->requireCompany())) {
            throw new AuthorizationException('System roles and other companies\' roles cannot be edited.');
        }

        /** @var list<string> $existing */
        $existing = $role->permissions()->pluck('name')->sort()->values()->all();
        $permissions = $this->grants->resolve($actor, $data->permissions, $existing);

        $this->db->transaction(function () use ($actor, $role, $data, $permissions, $existing): void {
            $old = ['name' => $role->name, 'description' => $role->description, 'permissions' => $existing];

            $role->fill(['name' => $data->name, 'description' => $data->description])->save();
            $role->syncPermissions($permissions);

            $new = ['name' => $role->name, 'description' => $role->description, 'permissions' => $permissions];

            if ($old !== $new) {
                $this->audit->record(AuditEvent::RoleUpdated, $role, $old, $new, metadata: [
                    'granted' => array_values(array_diff($permissions, $existing)),
                    'revoked' => array_values(array_diff($existing, $permissions)),
                ], actor: $actor);
            }
        });

        $this->registrar->forgetCachedPermissions();

        return $role;
    }
}
