<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Audit\Enums\AuditEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use PHPUnit\Framework\Attributes\Test;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

final class TwoFactorAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private function otp(User $user): string
    {
        return app(Google2FA::class)->getCurrentOtp(Crypt::decrypt((string) $user->fresh()?->two_factor_secret));
    }

    private function userWithConfirmedTwoFactor(): User
    {
        [, $user] = $this->companyWithMember();
        $google2fa = app(Google2FA::class);
        $user->forceFill([
            'two_factor_secret' => Crypt::encrypt($google2fa->generateSecretKey()),
            'two_factor_recovery_codes' => Crypt::encrypt((string) json_encode(['recovery-code-one', 'recovery-code-two'])),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $user;
    }

    #[Test]
    public function enabling_requires_a_recent_password_confirmation(): void
    {
        [, $user] = $this->companyWithMember();

        $this->actingAs($user)->post('/user/two-factor-authentication')->assertRedirect('/user/confirm-password');
        $this->assertNull($user->fresh()?->two_factor_secret);
    }

    #[Test]
    public function two_factor_is_enabled_only_after_confirming_a_valid_code(): void
    {
        [, $user] = $this->companyWithMember();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        $this->post('/user/two-factor-authentication')->assertSessionHas('status', 'two-factor-authentication-enabled');
        $this->assertNotNull($user->fresh()?->two_factor_secret);
        $this->assertFalse((bool) $user->fresh()?->hasConfirmedTwoFactor());

        $this->get('/settings/profile')->assertOk()->assertSee(__('account.two_factor.setup_key'));

        $this->post('/user/confirmed-two-factor-authentication', ['code' => '000000'])
            ->assertSessionHasErrorsIn('confirmTwoFactorAuthentication', 'code');
        $this->assertFalse((bool) $user->fresh()?->hasConfirmedTwoFactor());

        $this->post('/user/confirmed-two-factor-authentication', ['code' => $this->otp($user)])
            ->assertSessionHas('status', 'two-factor-authentication-confirmed');

        $this->assertTrue((bool) $user->fresh()?->hasConfirmedTwoFactor());
        $this->assertCount(1, $this->auditEntries(AuditEvent::AuthTwoFactorEnabled));
    }

    #[Test]
    public function sign_in_with_two_factor_requires_the_code(): void
    {
        $user = $this->userWithConfirmedTwoFactor();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();

        $this->get('/two-factor-challenge')->assertOk()->assertSee(__('account.two_factor_challenge.title'));

        $this->post('/two-factor-challenge', ['code' => '123456'])->assertRedirect('/two-factor-challenge');
        $this->assertGuest();

        $this->post('/two-factor-challenge', ['code' => $this->otp($user)])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
        $this->assertCount(1, $this->auditEntries(AuditEvent::AuthLogin));
    }

    #[Test]
    public function a_recovery_code_signs_in_once(): void
    {
        $user = $this->userWithConfirmedTwoFactor();

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->post('/two-factor-challenge', ['recovery_code' => 'recovery-code-one'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);

        $this->assertNotContains('recovery-code-one', $user->fresh()?->recoveryCodes() ?? []);
    }

    #[Test]
    public function two_factor_can_be_disabled_and_it_is_audited(): void
    {
        $user = $this->userWithConfirmedTwoFactor();

        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])
            ->delete('/user/two-factor-authentication')
            ->assertSessionHas('status', 'two-factor-authentication-disabled');

        $this->assertNull($user->fresh()?->two_factor_secret);
        $this->assertCount(1, $this->auditEntries(AuditEvent::AuthTwoFactorDisabled));
    }

    #[Test]
    public function the_dashboard_flags_accounts_without_two_factor(): void
    {
        [, $user] = $this->companyWithMember();

        $this->actingAs($user)->get('/dashboard')->assertSee(__('dashboard.attention.two_factor'));
        $this->actingAs($this->userWithConfirmedTwoFactor())->get('/dashboard')->assertDontSee(__('dashboard.attention.two_factor'));
    }
}
