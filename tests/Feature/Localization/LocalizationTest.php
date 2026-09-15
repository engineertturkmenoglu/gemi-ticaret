<?php

declare(strict_types=1);

namespace Tests\Feature\Localization;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class LocalizationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function english_is_the_fallback_for_guests(): void
    {
        $this->get('/login')->assertSee('Sign in')->assertSee('lang="en"', false);
    }

    #[Test]
    public function guests_get_their_browser_language_when_supported(): void
    {
        $this->withHeader('Accept-Language', 'tr-TR,tr;q=0.9,en;q=0.8')
            ->get('/login')
            ->assertSee('Oturum aç')
            ->assertSee('lang="tr"', false);

        $this->withHeader('Accept-Language', 'ja-JP')->get('/login')->assertSee('Sign in');
    }

    #[Test]
    public function guests_can_switch_language(): void
    {
        $this->from('/login')->get('/locale/tr')->assertRedirect('/login');

        $this->get('/login')->assertSee('Oturum aç');
    }

    #[Test]
    public function unsupported_languages_cannot_be_selected(): void
    {
        $this->get('/locale/xx')->assertNotFound();
    }

    #[Test]
    public function validation_messages_are_translated(): void
    {
        $this->withSession(['guest.locale' => 'tr'])
            ->post('/register', [])
            ->assertSessionHasErrors(['company_name' => 'şirket adı alanı zorunludur.']);
    }

    #[Test]
    public function the_company_default_language_applies_to_its_members(): void
    {
        $company = Company::factory()->create(['default_locale' => 'tr']);
        $user = $this->addMember($company);

        $this->actingAs($user)->get('/dashboard')->assertSee('Kontrol paneli')->assertSee('lang="tr"', false);
    }

    #[Test]
    public function a_personal_language_overrides_the_company_default(): void
    {
        $company = Company::factory()->create(['default_locale' => 'tr']);
        $user = $this->addMember($company);
        $user->forceFill(['locale' => 'en'])->save();

        $this->actingAs($user)->get('/dashboard')->assertSee('Dashboard')->assertDontSee('Kontrol paneli');
    }
}
