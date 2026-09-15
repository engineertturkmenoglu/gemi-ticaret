<?php

declare(strict_types=1);

namespace Tests\Feature\Membership;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class MemberManagementTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->atlas = Company::factory()->create(['name' => 'Atlas Commodities']);
        $this->owner = $this->memberWithRole($this->atlas, SystemRole::Owner);
    }

    private function membership(User $user, ?Company $company = null): CompanyMembership
    {
        return $this->tenant()->runForCompany($company ?? $this->atlas, fn () => CompanyMembership::query()->where('user_id', $user->id)->sole());
    }

    private function role(SystemRole $role): Role
    {
        return Role::query()->whereNull('company_id')->where('name', $role->value)->sole();
    }

    /**
     * @param  list<Permission>  $permissions
     */
    private function customRole(string $name, array $permissions): Role
    {
        return $this->tenant()->runForCompany($this->atlas, function () use ($name, $permissions): Role {
            $role = new Role(['name' => $name, 'guard_name' => 'web']);
            $role->forceFill(['company_id' => $this->atlas->id, 'is_system' => false])->save();
            $role->syncPermissions(array_map(static fn (Permission $p): string => $p->value, $permissions));

            return $role;
        });
    }

    private function can(User $user, Permission $permission): bool
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => $user->unsetRelation('roles')->unsetRelation('permissions')->can($permission->value));
    }

    #[Test]
    public function members_are_listed_with_roles_and_searchable_within_the_company_only(): void
    {
        $marco = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $marco->update(['name' => 'Marco Rossi']);
        $this->memberWithRole($this->atlas, SystemRole::Auditor)->update(['name' => 'Zeynep Arslan']);
        $rival = Company::factory()->create();
        $foreign = $this->memberWithRole($rival, SystemRole::Owner);
        $foreign->update(['name' => 'Marco Foreigner']);

        $this->actingAs($this->owner)->get('/settings/members')
            ->assertOk()
            ->assertSee('Marco Rossi')
            ->assertSee(SystemRole::OperationsManager->label())
            ->assertDontSee($foreign->email);

        $this->actingAs($this->owner)->get('/settings/members?q=Marco')
            ->assertOk()
            ->assertSee('Marco Rossi')
            ->assertDontSee('Marco Foreigner')
            ->assertDontSee('Zeynep Arslan');

        $this->actingAs($this->owner)->get('/settings/members?q='.urlencode($foreign->email))->assertDontSee('Marco Foreigner');
    }

    #[Test]
    public function viewing_members_requires_permission(): void
    {
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);

        $this->actingAs($field)->get('/settings/members')->assertForbidden();
        $this->actingAs($field)->get('/settings/members/invite')->assertForbidden();
        $this->actingAs($field)->get("/settings/members/{$this->membership($this->owner)->ulid}")->assertForbidden();
    }

    #[Test]
    public function another_companys_membership_does_not_exist_for_us(): void
    {
        $rival = Company::factory()->create();
        $foreign = $this->memberWithRole($rival, SystemRole::Auditor);
        $foreignMembership = $this->membership($foreign, $rival);

        $this->actingAs($this->owner)->get("/settings/members/{$foreignMembership->ulid}")->assertNotFound();
        $this->actingAs($this->owner)->put("/settings/members/{$foreignMembership->ulid}/roles", ['roles' => [$this->role(SystemRole::Owner)->ulid]])->assertNotFound();
        $this->actingAs($this->owner)->post("/settings/members/{$foreignMembership->ulid}/suspend")->assertNotFound();

        $this->assertSame(MembershipStatus::Active, $this->membership($foreign, $rival)->status);
    }

    #[Test]
    public function an_owner_changes_member_roles_and_it_is_audited(): void
    {
        $marco = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);

        $this->actingAs($this->owner)->put("/settings/members/{$this->membership($marco)->ulid}/roles", [
            'roles' => [$this->role(SystemRole::LogisticsCoordinator)->ulid, $this->role(SystemRole::PortOperator)->ulid],
        ])->assertSessionHasNoErrors();

        $this->assertTrue($this->can($marco, Permission::TripsImport));
        $this->assertTrue($this->can($marco, Permission::SofManage));

        $entry = $this->auditEntries(AuditEvent::MemberRolesChanged)->sole();
        $this->assertSame(['roles' => ['field_operator']], $entry->old_values);
        $this->assertEqualsCanonicalizing(['logistics_coordinator', 'port_operator'], $entry->new_values['roles'] ?? []);
    }

    #[Test]
    public function a_manager_cannot_manage_someone_with_more_permissions(): void
    {
        $peopleOps = $this->customRole('People ops', [Permission::UsersView, Permission::UsersManage, Permission::TripsView]);
        $manager = $this->memberWithRole($this->atlas, $peopleOps);
        $ownerMembership = $this->membership($this->owner);

        $this->actingAs($manager)->get("/settings/members/{$ownerMembership->ulid}")->assertForbidden();
        $this->actingAs($manager)->post("/settings/members/{$ownerMembership->ulid}/suspend")->assertForbidden();
        $this->actingAs($manager)->put("/settings/members/{$ownerMembership->ulid}/roles", ['roles' => [$this->role(SystemRole::FieldOperator)->ulid]])->assertForbidden();

        $this->assertTrue($this->can($this->owner, Permission::UsersManage));
        $this->assertSame(MembershipStatus::Active, $this->membership($this->owner)->status);
    }

    #[Test]
    public function a_manager_cannot_grant_roles_beyond_their_permissions(): void
    {
        $peopleOps = $this->customRole('People ops', [Permission::UsersView, Permission::UsersManage, Permission::TripsView, Permission::TripsCapture, Permission::OperationsView, Permission::DocumentsUpload]);
        $manager = $this->memberWithRole($this->atlas, $peopleOps);
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);

        $this->actingAs($manager)->from("/settings/members/{$this->membership($field)->ulid}")
            ->put("/settings/members/{$this->membership($field)->ulid}/roles", ['roles' => [$this->role(SystemRole::Administrator)->ulid]])
            ->assertSessionHasErrors('member');

        $this->assertFalse($this->can($field, Permission::UsersManage));
    }

    #[Test]
    public function the_last_administrator_cannot_remove_their_own_administration(): void
    {
        $this->actingAs($this->owner)
            ->put("/settings/members/{$this->membership($this->owner)->ulid}/roles", ['roles' => [$this->role(SystemRole::Executive)->ulid]])
            ->assertSessionHasErrors(['member' => __('members.errors.administration_retained')]);

        $this->assertTrue($this->can($this->owner, Permission::UsersManage));

        // With a second administrator the change is allowed.
        $this->memberWithRole($this->atlas, SystemRole::Administrator);
        $this->actingAs($this->owner)
            ->put("/settings/members/{$this->membership($this->owner)->ulid}/roles", ['roles' => [$this->role(SystemRole::Executive)->ulid]])
            ->assertSessionHasNoErrors();
        $this->assertFalse($this->can($this->owner, Permission::UsersManage));
    }

    #[Test]
    public function suspension_removes_access_immediately_and_reactivation_restores_it(): void
    {
        $marco = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $membership = $this->membership($marco);

        $this->actingAs($marco)->get('/dashboard')->assertOk();

        $this->actingAs($this->owner)->post("/settings/members/{$membership->ulid}/suspend")->assertSessionHasNoErrors();
        $this->actingAs($marco)->get('/dashboard')->assertRedirect(route('tenancy.no-access'));

        $this->actingAs($this->owner)->post("/settings/members/{$membership->ulid}/reactivate")->assertSessionHasNoErrors();
        $this->actingAs($marco)->get('/dashboard')->assertOk();
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertTrue($marco->unsetRelation('roles')->hasPermissionTo(Permission::OperationsView->value)));

        $this->assertCount(1, $this->auditEntries(AuditEvent::MemberSuspended));
        $this->assertCount(1, $this->auditEntries(AuditEvent::MemberReactivated));
    }

    #[Test]
    public function members_cannot_suspend_themselves_or_the_last_administrator(): void
    {
        $this->actingAs($this->owner)->post("/settings/members/{$this->membership($this->owner)->ulid}/suspend")
            ->assertSessionHasErrors(['member' => __('members.errors.cannot_suspend_self')]);

        $coOwner = $this->memberWithRole($this->atlas, SystemRole::Owner);
        $this->actingAs($coOwner)->post("/settings/members/{$this->membership($this->owner)->ulid}/suspend")->assertSessionHasNoErrors();
        $this->assertSame(MembershipStatus::Suspended, $this->membership($this->owner)->status);

        // A suspended owner no longer counts as an administrator; the co-owner is now the last one.
        $admin = $this->memberWithRole($this->atlas, SystemRole::Administrator);
        $this->actingAs($admin)->post("/settings/members/{$this->membership($coOwner)->ulid}/suspend")->assertForbidden();
    }

    #[Test]
    public function the_member_edit_page_locks_roles_the_actor_cannot_grant(): void
    {
        $admin = $this->memberWithRole($this->atlas, SystemRole::Administrator);
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);

        $response = $this->actingAs($admin)->get("/settings/members/{$this->membership($field)->ulid}")->assertOk();

        // Administrator lacks integrations.manage, so the owner role is locked for them.
        $html = (string) $response->getContent();
        $this->assertMatchesRegularExpression('/value="'.$this->role(SystemRole::Owner)->ulid.'"[^>]*disabled/', $html);
        $this->assertDoesNotMatchRegularExpression('/value="'.$this->role(SystemRole::Auditor)->ulid.'"[^>]*disabled/', $html);
    }
}
