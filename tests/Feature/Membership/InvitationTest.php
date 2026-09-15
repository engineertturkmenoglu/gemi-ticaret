<?php

declare(strict_types=1);

namespace Tests\Feature\Membership;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Membership\Notifications\MemberInvitationNotification;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\CompanyMembership;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

final class InvitationTest extends TestCase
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

    private function systemRole(SystemRole $role): Role
    {
        return Role::query()->whereNull('company_id')->where('name', $role->value)->sole();
    }

    /**
     * Invites through the HTTP flow and returns the invitation plus the plain token from the email.
     *
     * @param  list<SystemRole>  $roles
     * @return array{0: CompanyInvitation, 1: string}
     */
    private function invite(string $email, array $roles = [SystemRole::PortOperator], ?User $actor = null): array
    {
        Notification::fake();

        $this->actingAs($actor ?? $this->owner)->post('/settings/members/invite', [
            'email' => $email,
            'roles' => array_map(fn (SystemRole $r): string => $this->systemRole($r)->ulid, $roles),
        ])->assertSessionHasNoErrors()->assertRedirect('/settings/members');

        $token = null;
        Notification::assertSentOnDemand(MemberInvitationNotification::class, function (MemberInvitationNotification $n, array $channels, AnonymousNotifiable $notifiable) use ($email, &$token): bool {
            parse_str((string) parse_url($n->acceptUrl, PHP_URL_QUERY), $query);
            $token = $query['token'] ?? null;

            return $notifiable->routes['mail'] === strtolower($email);
        });

        $invitation = $this->tenant()->runForCompany($this->atlas, fn () => CompanyInvitation::query()->latest('id')->firstOrFail());
        $this->post('/logout');

        return [$invitation, (string) $token];
    }

    #[Test]
    public function inviting_stores_only_a_token_hash_and_is_audited(): void
    {
        [$invitation, $token] = $this->invite('Marco.Rossi@Example.com');

        $this->assertSame('marco.rossi@example.com', $invitation->email);
        $this->assertSame(64, strlen($token));
        $this->assertSame(hash('sha256', $token), $invitation->token_hash);
        $this->assertTrue($invitation->isPending());
        $this->assertSame($this->atlas->id, $this->auditEntries(AuditEvent::MemberInvited)->sole()->company_id);
    }

    #[Test]
    public function a_new_person_creates_an_account_and_joins_with_the_invited_roles(): void
    {
        [$invitation, $token] = $this->invite('marco@example.com', [SystemRole::PortOperator]);

        $this->get("/invitations/{$invitation->ulid}?token={$token}")
            ->assertOk()
            ->assertSee('Atlas Commodities')
            ->assertSee(__('members.accept.create_account'));

        $this->post("/invitations/{$invitation->ulid}/register", [
            'token' => $token,
            'name' => 'Marco Rossi',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
        ])->assertRedirect('/dashboard');

        $marco = User::query()->where('email', 'marco@example.com')->sole();
        $this->assertAuthenticatedAs($marco);
        $this->assertTrue($marco->hasVerifiedEmail());
        $this->assertSame($this->atlas->id, $marco->current_company_id);

        $this->tenant()->runForCompany($this->atlas, function () use ($marco): void {
            $this->assertSame(MembershipStatus::Active, CompanyMembership::query()->where('user_id', $marco->id)->sole()->status);
            $this->assertTrue($marco->can(Permission::SofManage->value));
            $this->assertFalse($marco->can(Permission::UsersManage->value));
        });

        $this->assertCount(1, $this->auditEntries(AuditEvent::InvitationAccepted));
        $this->get('/dashboard')->assertOk()->assertSee('Atlas Commodities');
    }

    #[Test]
    public function an_invitation_link_works_only_once(): void
    {
        [$invitation, $token] = $this->invite('marco@example.com');
        $payload = ['token' => $token, 'name' => 'Marco', 'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery'];

        $this->post("/invitations/{$invitation->ulid}/register", $payload)->assertRedirect('/dashboard');
        $this->post('/logout');

        $this->get("/invitations/{$invitation->ulid}?token={$token}")->assertOk()->assertSee(__('members.accept.unusable_title'));
    }

    #[Test]
    public function wrong_expired_or_revoked_tokens_are_unusable(): void
    {
        [$invitation, $token] = $this->invite('marco@example.com');

        $this->get("/invitations/{$invitation->ulid}?token=".str_repeat('x', 64))->assertSee(__('members.accept.unusable_title'));
        $this->get("/invitations/{$invitation->ulid}")->assertSee(__('members.accept.unusable_title'));
        $this->post("/invitations/{$invitation->ulid}/register", ['token' => 'guess', 'name' => 'X', 'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery'])
            ->assertRedirect();
        $this->assertFalse(User::query()->where('email', 'marco@example.com')->exists());

        $this->travel(8)->days();
        $this->get("/invitations/{$invitation->ulid}?token={$token}")->assertSee(__('members.accept.unusable_title'));
        $this->travelBack();

        [$second, $secondToken] = $this->invite('ece@example.com');
        $this->actingAs($this->owner)->delete("/settings/invitations/{$second->ulid}")->assertRedirect('/settings/members');
        $this->post('/logout');
        $this->get("/invitations/{$second->ulid}?token={$secondToken}")->assertSee(__('members.accept.unusable_title'));
        $this->assertCount(1, $this->auditEntries(AuditEvent::InvitationRevoked));
    }

    #[Test]
    public function an_existing_account_signs_in_and_joins_a_second_company(): void
    {
        $rival = Company::factory()->create(['name' => 'Beta Bulk']);
        $ece = $this->memberWithRole($rival, SystemRole::Owner);
        [$invitation, $token] = $this->invite($ece->email, [SystemRole::Executive]);

        $this->get("/invitations/{$invitation->ulid}?token={$token}")->assertSee(__('members.accept.sign_in'));
        $this->post("/invitations/{$invitation->ulid}/register", ['token' => $token, 'name' => 'Hijack', 'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery'])
            ->assertRedirect();
        $this->assertSame($ece->name, $ece->fresh()?->name);

        $this->actingAs($ece)->post("/invitations/{$invitation->ulid}/accept", ['token' => $token])->assertRedirect('/dashboard');

        $this->assertTrue($ece->fresh()?->canAccessCompany($this->atlas));
        $this->assertTrue($ece->fresh()?->canAccessCompany($rival));
        // Roles are per company: executive in Atlas, still owner in Beta.
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertFalse($ece->unsetRelation('roles')->unsetRelation('permissions')->can(Permission::UsersManage->value)));
        $this->tenant()->runForCompany($rival, fn () => $this->assertTrue($ece->unsetRelation('roles')->unsetRelation('permissions')->can(Permission::UsersManage->value)));
    }

    #[Test]
    public function an_invitation_cannot_be_accepted_by_a_different_account(): void
    {
        [$invitation, $token] = $this->invite('marco@example.com');
        $intruder = User::factory()->create(['email' => 'intruder@example.com']);

        $this->actingAs($intruder)->get("/invitations/{$invitation->ulid}?token={$token}")->assertSee(__('members.accept.wrong_account', ['email' => 'marco@example.com']));
        $this->actingAs($intruder)->post("/invitations/{$invitation->ulid}/accept", ['token' => $token])
            ->assertSessionHasErrors('invitation');

        $this->assertFalse($intruder->fresh()?->canAccessCompany($this->atlas));
        $this->assertTrue($invitation->fresh() === null || $this->tenant()->runAsSystem(fn () => $invitation->fresh()?->isPending()));
    }

    #[Test]
    public function roles_beyond_the_inviters_permissions_cannot_be_granted(): void
    {
        $hr = $this->tenant()->runForCompany($this->atlas, function (): Role {
            $role = new Role(['name' => 'HR', 'guard_name' => 'web']);
            $role->forceFill(['company_id' => $this->atlas->id, 'is_system' => false])->save();
            $role->syncPermissions([Permission::UsersView->value, Permission::UsersInvite->value, Permission::TripsView->value]);

            return $role;
        });
        $recruiter = $this->memberWithRole($this->atlas, $hr);

        $this->actingAs($recruiter)->get('/settings/members/invite')->assertOk()
            ->assertDontSee(SystemRole::Owner->label());

        $this->actingAs($recruiter)->post('/settings/members/invite', [
            'email' => 'new-owner@example.com',
            'roles' => [$this->systemRole(SystemRole::Owner)->ulid],
        ])->assertSessionHasErrors('email');

        $this->assertSame(0, $this->tenant()->runForCompany($this->atlas, fn () => CompanyInvitation::query()->count()));
    }

    #[Test]
    public function active_members_cannot_be_invited_again_and_foreign_roles_are_rejected(): void
    {
        $member = $this->memberWithRole($this->atlas, SystemRole::Auditor);
        $rival = Company::factory()->create();
        $foreignRole = $this->tenant()->runForCompany($rival, function () use ($rival): Role {
            $role = new Role(['name' => 'Rival desk', 'guard_name' => 'web']);
            $role->forceFill(['company_id' => $rival->id, 'is_system' => false])->save();

            return $role;
        });

        $this->actingAs($this->owner)->post('/settings/members/invite', ['email' => $member->email, 'roles' => [$this->systemRole(SystemRole::Executive)->ulid]])
            ->assertSessionHasErrors('email');
        $this->actingAs($this->owner)->post('/settings/members/invite', ['email' => 'x@example.com', 'roles' => [$foreignRole->ulid]])
            ->assertSessionHasErrors('email');
    }

    #[Test]
    public function the_invitation_email_is_sent_from_the_queue_in_the_company_language(): void
    {
        config(['queue.default' => 'database']);
        $this->atlas->update(['default_locale' => 'tr']);

        $this->actingAs($this->owner)->post('/settings/members/invite', [
            'email' => 'marco@example.com',
            'roles' => [$this->systemRole(SystemRole::PortOperator)->ulid],
        ])->assertSessionHasNoErrors();

        $this->tenant()->clear();
        Context::flush();
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1])->assertSuccessful();

        $this->assertSame(0, \DB::table('failed_jobs')->count());
        $this->assertSame(0, \DB::table('jobs')->count());

        /** @var ArrayTransport $transport */
        $transport = Mail::mailer('array')->getSymfonyTransport();
        $message = $transport->messages()->sole()->getOriginalMessage();
        $this->assertInstanceOf(Email::class, $message);
        $this->assertSame('CargoFlow üzerinde Atlas Commodities şirketine davet edildiniz', $message->getSubject());
        $this->assertStringContainsString('/invitations/', (string) $message->getTextBody());
        $this->assertSame('marco@example.com', $message->getTo()[0]->getAddress());
    }

    #[Test]
    public function members_cannot_touch_another_companys_invitations(): void
    {
        $rival = Company::factory()->create();
        $foreign = $this->tenant()->runForCompany($rival, function (): CompanyInvitation {
            $invitation = new CompanyInvitation;
            $invitation->forceFill(['email' => 'secret@rival.test', 'token_hash' => hash('sha256', 'x'), 'role_ids' => [], 'expires_at' => now()->addDay()])->save();

            return $invitation;
        });

        $this->actingAs($this->owner)->delete("/settings/invitations/{$foreign->ulid}")->assertNotFound();
        $this->actingAs($this->owner)->get('/settings/members')->assertDontSee('secret@rival.test');
        $this->assertTrue($this->tenant()->runAsSystem(fn () => $foreign->fresh()?->isPending()));
    }
}
