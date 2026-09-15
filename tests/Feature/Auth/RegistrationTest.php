<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Localization\Services\LocaleResolver;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'company_name' => 'Atlas Commodities',
            'name' => 'Deniz Kaya',
            'email' => 'Deniz@Atlas-Commodities.test',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
            'timezone' => 'Europe/Istanbul',
        ], $overrides);
    }

    #[Test]
    public function the_registration_screen_renders(): void
    {
        $this->get('/register')->assertOk()->assertSee(__('account.register.title'));
    }

    #[Test]
    public function registering_creates_the_owner_their_company_and_an_active_membership(): void
    {
        Notification::fake();

        $this->post('/register', $this->payload())->assertRedirect('/dashboard');

        $user = User::query()->where('email', 'deniz@atlas-commodities.test')->sole();
        $company = Company::query()->where('name', 'Atlas Commodities')->sole();

        $this->assertAuthenticatedAs($user);
        $this->assertSame('atlas-commodities', $company->slug);
        $this->assertSame('Europe/Istanbul', $company->default_timezone);
        $this->assertSame('en', $company->default_locale);
        $this->assertSame('USD', $company->reporting_currency);
        $this->assertSame($company->id, $user->current_company_id);

        $membership = $this->tenant()->runForCompany($company, fn () => CompanyMembership::query()->sole());
        $this->assertSame($user->id, $membership->user_id);
        $this->assertSame(MembershipStatus::Active, $membership->status);

        $registered = $this->auditEntries(AuditEvent::CompanyRegistered)->sole();
        $this->assertSame($company->id, $registered->company_id);
        $this->assertSame($user->id, $registered->actor_user_id);

        Notification::assertSentTo($user, VerifyEmail::class);
    }

    #[Test]
    public function the_company_inherits_the_language_the_user_registered_in(): void
    {
        Notification::fake();

        $this->withSession([LocaleResolver::SESSION_KEY => 'tr'])->post('/register', $this->payload());

        $this->assertSame('tr', Company::query()->sole()->default_locale);
        // The owner follows the company default rather than a pinned personal override.
        $this->assertNull(User::query()->sole()->locale);
    }

    #[Test]
    public function slugs_stay_unique_for_companies_with_the_same_name(): void
    {
        Notification::fake();
        Company::factory()->create(['name' => 'Atlas Commodities', 'slug' => 'atlas-commodities']);

        $this->post('/register', $this->payload());

        $this->assertCount(2, Company::query()->where('name', 'Atlas Commodities')->pluck('slug')->unique());
    }

    #[Test]
    public function an_invalid_timezone_is_rejected(): void
    {
        $this->post('/register', $this->payload(['timezone' => 'Mars/Olympus']))->assertSessionHasErrors('timezone');

        $this->assertSame(0, Company::query()->count());
    }

    #[Test]
    public function a_missing_company_name_or_duplicate_email_is_rejected(): void
    {
        User::factory()->create(['email' => 'deniz@atlas-commodities.test']);

        $this->post('/register', $this->payload(['company_name' => '', 'email' => 'deniz@atlas-commodities.test']))
            ->assertSessionHasErrors(['company_name', 'email']);

        $this->assertGuest();
        $this->assertSame(0, Company::query()->count());
    }
}
