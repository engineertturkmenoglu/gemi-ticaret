<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\SystemRole;
use App\Models\Role;
use Illuminate\Database\ConnectionInterface;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Idempotently aligns the database with the code-defined catalog: creates missing permissions,
 * removes retired ones, and sets system roles to exactly their defined permission sets.
 * Run on every deploy (`cargoflow:sync-permissions`).
 */
final readonly class SyncPermissionCatalog
{
    public function __construct(
        private ConnectionInterface $db,
        private PermissionRegistrar $registrar,
    ) {}

    /**
     * @return array{permissions: int, removed: int, system_roles: int}
     */
    public function __invoke(): array
    {
        $guard = (string) config('auth.defaults.guard', 'web');

        $result = $this->db->transaction(function () use ($guard): array {
            $existing = PermissionModel::query()->where('guard_name', $guard)->pluck('id', 'name');
            $now = now();

            $missing = array_diff(Permission::values(), $existing->keys()->all());
            PermissionModel::query()->insert(array_map(
                static fn (string $name): array => ['name' => $name, 'guard_name' => $guard, 'created_at' => $now, 'updated_at' => $now],
                array_values($missing),
            ));

            $retired = array_diff($existing->keys()->all(), Permission::values());
            $removed = $retired === [] ? 0 : PermissionModel::query()->where('guard_name', $guard)->whereIn('name', $retired)->delete();

            $ids = PermissionModel::query()->where('guard_name', $guard)->pluck('id', 'name');

            foreach (SystemRole::cases() as $systemRole) {
                $role = Role::query()->whereNull('company_id')->where('name', $systemRole->value)->where('guard_name', $guard)->first();

                if ($role === null) {
                    $role = new Role(['name' => $systemRole->value, 'guard_name' => $guard]);
                    $role->forceFill(['is_system' => true, 'company_id' => null])->save();
                }

                $role->permissions()->sync(array_map(
                    static fn (Permission $p): int => (int) $ids[$p->value],
                    $systemRole->permissions(),
                ));
            }

            return ['permissions' => count($ids), 'removed' => (int) $removed, 'system_roles' => count(SystemRole::cases())];
        });

        $this->registrar->forgetCachedPermissions();

        return $result;
    }
}
