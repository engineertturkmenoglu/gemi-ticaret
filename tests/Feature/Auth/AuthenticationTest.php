<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Audit\Enums\AuditEvent;
use App\Models\AuditChainHead;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_login_screen_renders(): void
    {
        $this->get('/login')->assertOk()->assertSee(__('account.login.title'));
    }

    #[Test]
    public function guests_are_sent_to_login(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
    }

    #[Test]
    public function a_member_can_sign_in_and_it_is_audited_on_their_company_chain(): void
    {
        [$company, $user] = $this->companyWithMember();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
        $entry = $this->auditEntries(AuditEvent::AuthLogin)->sole();
        $this->assertSame($company->id, $entry->company_id);
        $this->assertSame($user->id, $entry->actor_user_id);
    }

    #[Test]
    public function email_is_case_insensitive(): void
    {
        [, $user] = $this->companyWithMember();

        $this->post('/login', ['email' => strtoupper($user->email), 'password' => 'password'])->assertRedirect('/dashboard');

        $this->assertAuthenticatedAs($user);
    }

    #[Test]
    public function a_wrong_password_is_rejected_and_audited_without_an_actor(): void
    {
        [$company, $user] = $this->companyWithMember();

        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors('email');

        $this->assertGuest();
        $entry = $this->auditEntries(AuditEvent::AuthLoginFailed)->sole();
        $this->assertSame($company->id, $entry->company_id);
        $this->assertNull($entry->actor_user_id);
    }

    #[Test]
    public function an_unknown_email_is_audited_on_the_platform_chain(): void
    {
        $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'password'])->assertSessionHasErrors('email');

        $entry = $this->auditEntries(AuditEvent::AuthLoginFailed)->sole();
        $this->assertSame(AuditChainHead::PLATFORM_CHAIN, $entry->chain_key);
        $this->assertSame(['email' => 'nobody@example.com'], $entry->metadata);
    }

    #[Test]
    public function login_attempts_are_rate_limited(): void
    {
        [, $user] = $this->companyWithMember();

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-password']);
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertTooManyRequests();
        $this->assertGuest();
    }

    #[Test]
    public function a_user_can_sign_out_and_it_is_audited(): void
    {
        [, $user] = $this->companyWithMember();

        $this->actingAs($user)->post('/logout')->assertRedirect('/');

        $this->assertGuest();
        $this->assertCount(1, $this->auditEntries(AuditEvent::AuthLogout));
    }

    #[Test]
    public function unverified_users_must_verify_before_entering_the_workspace(): void
    {
        $company = Company::factory()->create();
        $user = $this->addMember($company, User::factory()->unverified()->create());

        $this->actingAs($user)->get('/dashboard')->assertRedirect('/email/verify');
        $this->actingAs($user)->get('/email/verify')->assertOk()->assertSee($user->email);
    }
}
