<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Identity\Actions\SyncPermissionCatalog;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\SystemRole;
use App\Models\Role;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission as PermissionModel;
use Tests\TestCase;

final class PermissionCatalogTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_database_catalog_matches_the_code(): void
    {
        $this->assertEqualsCanonicalizing(Permission::values(), PermissionModel::query()->pluck('name')->all());

        foreach (SystemRole::cases() as $systemRole) {
            $role = Role::query()->whereNull('company_id')->where('name', $systemRole->value)->sole();

            $this->assertTrue($role->is_system);
            $this->assertEqualsCanonicalizing(
                array_map(static fn (Permission $p): string => $p->value, $systemRole->permissions()),
                $role->permissions()->pluck('name')->all(),
                "System role [{$systemRole->value}] drifted from its definition.",
            );
        }
    }

    #[Test]
    public function syncing_is_idempotent_and_repairs_drift(): void
    {
        $executive = Role::query()->whereNull('company_id')->where('name', SystemRole::Executive->value)->sole();
        $executive->givePermissionTo(Permission::RolesManage->value);
        PermissionModel::query()->create(['name' => 'legacy.retired', 'guard_name' => 'web']);

        $result = app(SyncPermissionCatalog::class)();
        app(SyncPermissionCatalog::class)();

        $this->assertSame(1, $result['removed']);
        $this->assertFalse(PermissionModel::query()->where('name', 'legacy.retired')->exists());
        $this->assertFalse($executive->fresh()?->hasPermissionTo(Permission::RolesManage->value));
        $this->assertSame(count(SystemRole::cases()), Role::query()->where('is_system', true)->count());
    }

    #[Test]
    public function the_owner_holds_every_permission_and_the_field_operator_very_few(): void
    {
        $this->assertCount(count(Permission::cases()), SystemRole::Owner->permissions());
        $this->assertNotContains(Permission::RolesManage, SystemRole::FieldOperator->permissions());
        $this->assertContains(Permission::AuditView, SystemRole::Auditor->permissions());
        $this->assertNotContains(Permission::CostsManage, SystemRole::Auditor->permissions());
    }

    #[Test]
    public function every_permission_role_and_audit_event_is_translated_in_every_locale(): void
    {
        foreach (array_keys((array) config('cargoflow.locales')) as $locale) {
            app()->setLocale($locale);

            foreach (Permission::cases() as $permission) {
                $this->assertStringStartsNotWith('permissions.', $permission->label(), "[{$locale}] {$permission->value}");
                $this->assertStringStartsNotWith('permissions.', $permission->moduleLabel(), "[{$locale}] module {$permission->module()}");
            }

            foreach (SystemRole::cases() as $role) {
                $this->assertStringStartsNotWith('permissions.', $role->label(), "[{$locale}] {$role->value}");
                $this->assertStringStartsNotWith('permissions.', $role->description(), "[{$locale}] {$role->value}");
            }

            foreach (AuditEvent::cases() as $event) {
                $this->assertStringStartsNotWith('audit.', $event->label(), "[{$locale}] {$event->value}");
            }
        }
    }
}
