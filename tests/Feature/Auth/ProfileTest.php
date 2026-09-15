<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Audit\Enums\AuditEvent;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ProfileTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_profile_page_renders(): void
    {
        [, $user] = $this->companyWithMember();

        $this->actingAs($user)->get('/settings/profile')
            ->assertOk()
            ->assertSee(__('account.profile.information'))
            ->assertSee('Europe/Istanbul');
    }

    #[Test]
    public function profile_preferences_are_saved_and_audited_with_a_diff(): void
    {
        [$company, $user] = $this->companyWithMember();
        $originalName = $user->name;

        $this->actingAs($user)->from('/settings/profile')->put('/user/profile-information', [
            'name' => 'Deniz Kaya',
            'email' => $user->email,
            'locale' => 'tr',
            'timezone' => 'America/New_York',
        ])->assertRedirect('/settings/profile')->assertSessionHasNoErrors();

        $user->refresh();
        $this->assertSame('Deniz Kaya', $user->name);
        $this->assertSame('tr', $user->locale);
        $this->assertSame('America/New_York', $user->timezone);

        $entry = $this->auditEntries(AuditEvent::ProfileUpdated)->sole();
        $this->assertSame($company->id, $entry->company_id);
        $this->assertSame($originalName, $entry->old_values['name'] ?? null);
        $this->assertSame('America/New_York', $entry->new_values['timezone'] ?? null);
    }

    #[Test]
    public function empty_preferences_fall_back_to_company_defaults(): void
    {
        [, $user] = $this->companyWithMember();
        $user->forceFill(['locale' => 'tr', 'timezone' => 'Asia/Tokyo'])->save();

        $this->actingAs($user)->put('/user/profile-information', [
            'name' => $user->name,
            'email' => $user->email,
            'locale' => '',
            'timezone' => '',
        ])->assertSessionHasNoErrors();

        $this->assertNull($user->fresh()?->locale);
        $this->assertNull($user->fresh()?->timezone);
    }

    #[Test]
    public function unsupported_locales_and_timezones_are_rejected(): void
    {
        [, $user] = $this->companyWithMember();

        $this->actingAs($user)->put('/user/profile-information', [
            'name' => $user->name,
            'email' => $user->email,
            'locale' => 'xx',
            'timezone' => 'Europe/Atlantis',
        ])->assertSessionHasErrorsIn('updateProfileInformation', ['locale', 'timezone']);
    }

    #[Test]
    public function changing_the_email_requires_verifying_it_again(): void
    {
        Notification::fake();
        [, $user] = $this->companyWithMember();

        $this->actingAs($user)->put('/user/profile-information', [
            'name' => $user->name,
            'email' => 'new-address@example.com',
        ])->assertSessionHasNoErrors();

        $this->assertFalse($user->fresh()?->hasVerifiedEmail());
        Notification::assertSentTo($user->fresh(), VerifyEmail::class);
    }

    #[Test]
    public function the_password_can_be_changed_with_the_current_password_and_it_is_audited(): void
    {
        [, $user] = $this->companyWithMember();

        $this->actingAs($user)->put('/user/password', [
            'current_password' => 'password',
            'password' => 'a-brand-new-password',
            'password_confirmation' => 'a-brand-new-password',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('a-brand-new-password', (string) $user->fresh()?->password));
        $entry = $this->auditEntries(AuditEvent::AuthPasswordChanged)->sole();
        $this->assertStringNotContainsString('a-brand-new-password', (string) json_encode($entry->toArray()));
    }

    #[Test]
    public function a_wrong_current_password_is_rejected(): void
    {
        [, $user] = $this->companyWithMember();

        $this->actingAs($user)->put('/user/password', [
            'current_password' => 'not-my-password',
            'password' => 'a-brand-new-password',
            'password_confirmation' => 'a-brand-new-password',
        ])->assertSessionHasErrorsIn('updatePassword', 'current_password');

        $this->assertTrue(Hash::check('password', (string) $user->fresh()?->password));
        $this->assertCount(0, $this->auditEntries(AuditEvent::AuthPasswordChanged));
    }
}
