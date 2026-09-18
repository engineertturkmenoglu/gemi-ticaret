<?php

declare(strict_types=1);

namespace Tests\Feature\Identity;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Identity\Actions\CreateCustomRole;
use App\Domain\Identity\DTOs\CustomRoleData;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Identity\Exceptions\PrivilegeEscalationAttempt;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class RoleManagementTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->atlas = Company::factory()->create(['name' => 'Atlas']);
        $this->owner = $this->memberWithRole($this->atlas, SystemRole::Owner);
    }

    /**
     * @param  list<Permission>  $permissions
     */
    private function customRole(Company $company, string $name, array $permissions): Role
    {
        return $this->tenant()->runForCompany($company, function () use ($company, $name, $permissions): Role {
            $role = new Role(['name' => $name, 'guard_name' => 'web']);
            $role->forceFill(['company_id' => $company->id, 'is_system' => false])->save();
            $role->syncPermissions(array_map(static fn (Permission $p): string => $p->value, $permissions));

            return $role;
        });
    }

    #[Test]
    public function members_with_roles_view_see_built_in_and_custom_roles(): void
    {
        $this->customRole($this->atlas, 'Night shift planner', [Permission::TripsView]);

        $this->actingAs($this->owner)->get('/settings/roles')
            ->assertOk()
            ->assertSee('Night shift planner')
            ->assertSee(SystemRole::OperationsManager->label());

        // Configuration lives behind one door; what is on it depends on what you may configure.
        $this->actingAs($this->owner)->get('/settings')->assertOk()
            ->assertSee('data-settings-section="roles"', false)
            ->assertSee('data-settings-section="audit"', false);
    }

    #[Test]
    public function members_without_the_permission_are_forbidden_and_do_not_see_the_menu(): void
    {
        $fieldOperator = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);

        $this->actingAs($fieldOperator)->get('/settings/roles')->assertForbidden()->assertSee(__('errors.403.title'));
        $this->actingAs($fieldOperator)->get('/settings/roles/create')->assertForbidden();
        $this->actingAs($fieldOperator)->post('/settings/roles', ['name' => 'Sneaky', 'permissions' => [Permission::RolesManage->value]])->assertForbidden();
        $this->actingAs($fieldOperator)->get('/dashboard')->assertDontSee(__('ui.nav.roles'));
        $this->actingAs($fieldOperator)->get('/settings')->assertOk()
            ->assertDontSee('data-settings-section="roles"', false)
            ->assertDontSee('data-settings-section="audit"', false);

        $this->assertFalse(Role::query()->where('name', 'Sneaky')->exists());
    }

    #[Test]
    public function a_custom_role_is_created_for_the_current_company_and_audited(): void
    {
        $this->actingAs($this->owner)->post('/settings/roles', [
            'name' => '  Draft   surveyor ',
            'description' => 'Reads survey data',
            'permissions' => [Permission::OperationsView->value, Permission::DocumentsView->value],
            'company_id' => Company::factory()->create()->id,
        ])->assertRedirect();

        $role = Role::query()->where('name', 'Draft surveyor')->sole();
        $this->assertSame($this->atlas->id, $role->company_id);
        $this->assertFalse($role->is_system);
        $this->assertEqualsCanonicalizing([Permission::OperationsView->value, Permission::DocumentsView->value], $role->permissions()->pluck('name')->all());

        $entry = $this->auditEntries(AuditEvent::RoleCreated)->sole();
        $this->assertSame($this->atlas->id, $entry->company_id);
        $this->assertSame($this->owner->id, $entry->actor_user_id);
    }

    #[Test]
    public function built_in_role_names_are_reserved_in_every_language(): void
    {
        foreach (['Owner', 'sahip', 'Operations manager', 'operations_manager', 'Denetçi'] as $name) {
            $this->actingAs($this->owner)->post('/settings/roles', ['name' => $name, 'permissions' => []])
                ->assertSessionHasErrors('name');
        }

        $this->assertSame(0, Role::query()->where('is_system', false)->count());
    }

    #[Test]
    public function names_are_unique_per_company_only(): void
    {
        $rival = Company::factory()->create();
        $this->customRole($rival, 'Planner', []);

        $this->actingAs($this->owner)->post('/settings/roles', ['name' => 'Planner', 'permissions' => []])->assertSessionHasNoErrors();
        $this->actingAs($this->owner)->post('/settings/roles', ['name' => 'Planner', 'permissions' => []])->assertSessionHasErrors('name');
    }

    #[Test]
    public function a_role_manager_cannot_grant_permissions_they_do_not_hold(): void
    {
        $roleAdmin = $this->customRole($this->atlas, 'Role admin', [Permission::RolesView, Permission::RolesManage, Permission::TripsView]);
        $manager = $this->memberWithRole($this->atlas, $roleAdmin);

        $this->actingAs($manager)->post('/settings/roles', [
            'name' => 'Escalated',
            'permissions' => [Permission::TripsView->value, Permission::FinanceView->value],
        ])->assertSessionHasErrors('permissions');

        $this->assertFalse(Role::query()->where('name', 'Escalated')->exists());

        // The Action enforces the rule too, independent of HTTP validation.
        $this->expectException(PrivilegeEscalationAttempt::class);
        $this->tenant()->runForCompany($this->atlas, fn () => app(CreateCustomRole::class)(
            $manager,
            new CustomRoleData('Escalated', null, [Permission::CompanySettingsManage->value]),
        ));
    }

    #[Test]
    public function editing_preserves_permissions_the_editor_does_not_hold(): void
    {
        $finance = $this->customRole($this->atlas, 'Finance desk', [Permission::FinanceView, Permission::InvoicesApprove, Permission::TripsView]);
        $roleAdmin = $this->customRole($this->atlas, 'Role admin', [Permission::RolesView, Permission::RolesManage, Permission::TripsView, Permission::OperationsView]);
        $manager = $this->memberWithRole($this->atlas, $roleAdmin);

        $this->actingAs($manager)->put("/settings/roles/{$finance->ulid}", [
            'name' => 'Finance desk',
            'permissions' => [Permission::OperationsView->value],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $this->assertEqualsCanonicalizing(
            [Permission::FinanceView->value, Permission::InvoicesApprove->value, Permission::OperationsView->value],
            $finance->fresh()?->permissions()->pluck('name')->all(),
        );

        $entry = $this->auditEntries(AuditEvent::RoleUpdated)->sole();
        $this->assertSame([Permission::OperationsView->value], $entry->metadata['granted'] ?? null);
        $this->assertSame([Permission::TripsView->value], $entry->metadata['revoked'] ?? null);
    }

    #[Test]
    public function built_in_roles_cannot_be_edited_or_deleted(): void
    {
        $executive = Role::query()->whereNull('company_id')->where('name', SystemRole::Executive->value)->sole();

        $this->actingAs($this->owner)->get("/settings/roles/{$executive->ulid}")->assertOk()->assertSee(__('roles.read_only_notice'));
        $this->actingAs($this->owner)->get("/settings/roles/{$executive->ulid}/edit")->assertForbidden();
        $this->actingAs($this->owner)->put("/settings/roles/{$executive->ulid}", ['name' => 'Boss', 'permissions' => []])->assertForbidden();
        $this->actingAs($this->owner)->delete("/settings/roles/{$executive->ulid}")->assertForbidden();

        $this->assertSame(SystemRole::Executive->value, $executive->fresh()?->name);
    }

    #[Test]
    public function another_companys_custom_role_does_not_exist_for_us(): void
    {
        $rival = Company::factory()->create();
        $secret = $this->customRole($rival, 'Rival secret desk', [Permission::FinanceView]);

        $this->actingAs($this->owner)->get('/settings/roles')->assertDontSee('Rival secret desk');
        $this->actingAs($this->owner)->get("/settings/roles/{$secret->ulid}")->assertNotFound();
        $this->actingAs($this->owner)->get("/settings/roles/{$secret->ulid}/edit")->assertNotFound();
        $this->actingAs($this->owner)->put("/settings/roles/{$secret->ulid}", ['name' => 'Hijacked', 'permissions' => []])->assertNotFound();
        $this->actingAs($this->owner)->delete("/settings/roles/{$secret->ulid}")->assertNotFound();

        $this->assertSame('Rival secret desk', $secret->fresh()?->name);
    }

    #[Test]
    public function a_role_in_use_cannot_be_deleted_until_members_are_reassigned(): void
    {
        $planner = $this->customRole($this->atlas, 'Planner', [Permission::TripsView]);
        $member = $this->memberWithRole($this->atlas, $planner);

        $this->actingAs($this->owner)->from("/settings/roles/{$planner->ulid}")
            ->delete("/settings/roles/{$planner->ulid}")
            ->assertSessionHasErrors('role');
        $this->assertNotNull($planner->fresh());

        $this->tenant()->runForCompany($this->atlas, fn () => $member->removeRole($planner));

        $this->actingAs($this->owner)->delete("/settings/roles/{$planner->ulid}")->assertRedirect('/settings/roles');
        $this->assertNull($planner->fresh());
        $this->assertCount(1, $this->auditEntries(AuditEvent::RoleDeleted));
    }

    #[Test]
    public function permissions_are_evaluated_for_the_current_company_only(): void
    {
        $rival = Company::factory()->create();
        $this->addMember($rival, $this->owner);
        $this->grantRoles($rival, $this->owner, SystemRole::FieldOperator);

        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertTrue($this->owner->unsetRelation('roles')->unsetRelation('permissions')->can(Permission::RolesManage->value)));
        $this->tenant()->runForCompany($rival, fn () => $this->assertFalse($this->owner->unsetRelation('roles')->unsetRelation('permissions')->can(Permission::RolesManage->value)));

        $this->actingAs($this->owner)->withSession(['tenant.company_id' => $this->atlas->id])->get('/settings/roles')->assertOk();
        $this->actingAs($this->owner)->post('/companies/switch', ['company' => $rival->ulid]);
        $this->actingAs($this->owner)->get('/settings/roles')->assertForbidden();
    }

    #[Test]
    public function registration_grants_the_owner_role_in_the_new_company_only(): void
    {
        Notification::fake();

        $this->post('/logout');
        $this->post('/register', [
            'company_name' => 'Beta Bulk',
            'name' => 'Ece Demir',
            'email' => 'ece@beta.test',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
        ]);

        $user = User::query()->where('email', 'ece@beta.test')->sole();
        $beta = Company::query()->where('name', 'Beta Bulk')->sole();

        $this->tenant()->runForCompany($beta, fn () => $this->assertTrue($user->hasRole(SystemRole::Owner->value)));
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertFalse($user->unsetRelation('roles')->hasRole(SystemRole::Owner->value)));
    }
}
