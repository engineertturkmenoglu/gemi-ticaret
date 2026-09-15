<?php

declare(strict_types=1);

namespace Tests\Feature\Settings;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\Services\QuantityFormatter;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CompanySettingsTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->atlas = Company::factory()->create(['name' => 'Atlas', 'default_locale' => 'en', 'default_timezone' => 'UTC']);
        $this->owner = $this->memberWithRole($this->atlas, SystemRole::Owner);
    }

    /**
     * @return array<string, string>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Atlas Commodities',
            'country_code' => 'TR',
            'default_locale' => 'tr',
            'default_timezone' => 'Europe/Istanbul',
            'reporting_currency' => 'EUR',
            'mass_unit' => 'lt',
            'volume_unit' => 'bbl',
        ], $overrides);
    }

    #[Test]
    public function iso_currencies_are_seeded_as_reference_data(): void
    {
        $this->assertSame(2, DB::table('currencies')->where('code', 'USD')->value('minor_units'));
        $this->assertSame(0, DB::table('currencies')->where('code', 'JPY')->value('minor_units'));
        $this->assertSame(3, DB::table('currencies')->where('code', 'KWD')->value('minor_units'));
        $this->assertTrue((bool) DB::table('currencies')->where('code', 'XOF')->value('is_active'));
        $this->assertFalse((bool) DB::table('currencies')->where('code', 'XAU')->value('is_active'));
    }

    #[Test]
    public function owners_can_open_the_settings_page(): void
    {
        $this->actingAs($this->owner)->get('/settings/company')
            ->assertOk()
            ->assertSee(__('company_settings.fields.reporting_currency'))
            ->assertSee('KWD')
            ->assertSee(__('units.names.lt'));
    }

    #[Test]
    public function members_without_permission_cannot_view_or_change_settings(): void
    {
        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);

        $this->actingAs($operations)->get('/settings/company')->assertForbidden();
        $this->actingAs($operations)->put('/settings/company', $this->payload())->assertForbidden();

        $this->assertSame('Atlas', $this->atlas->fresh()?->name);
    }

    #[Test]
    public function settings_are_saved_and_audited_once_with_a_diff(): void
    {
        $this->actingAs($this->owner)->put('/settings/company', $this->payload())
            ->assertRedirect('/settings/company')
            ->assertSessionHasNoErrors();

        $company = $this->atlas->fresh();
        $this->assertNotNull($company);
        $this->assertSame('tr', $company->default_locale);
        $this->assertSame('EUR', $company->reporting_currency);
        $this->assertSame(UnitOfMeasure::LongTon, $company->mass_unit);
        $this->assertSame(UnitOfMeasure::UsBarrel, $company->volume_unit);

        $entry = $this->auditEntries(AuditEvent::CompanySettingsUpdated)->sole();
        $this->assertSame(['USD', 'EUR'], [$entry->old_values['reporting_currency'] ?? null, $entry->new_values['reporting_currency'] ?? null]);
        $this->assertSame('lt', $entry->new_values['mass_unit'] ?? null);
        $this->assertCount(0, $this->auditEntries(AuditEvent::ModelUpdated)->where('subject_type', 'company'));
    }

    #[Test]
    public function the_new_defaults_apply_to_members_without_their_own_preference(): void
    {
        $this->actingAs($this->owner)->put('/settings/company', $this->payload());

        $this->actingAs($this->owner)->get('/dashboard')
            ->assertSee('Kontrol paneli')
            ->assertSee('Uzun ton');

        $formatted = $this->tenant()->runForCompany($this->atlas->fresh() ?? $this->atlas, fn () => app(QuantityFormatter::class)
            ->format(Quantity::of('18500', UnitOfMeasure::MetricTonne), scale: 2, locale: 'tr'));
        $this->assertSame('18.207,82 LT', $formatted);
    }

    #[Test]
    public function a_freshly_registered_owner_follows_the_company_language(): void
    {
        Notification::fake();
        $this->post('/logout');
        $this->post('/register', [
            'company_name' => 'Beta Bulk', 'name' => 'Ece Demir', 'email' => 'ece@beta.test',
            'password' => 'correct-horse-battery', 'password_confirmation' => 'correct-horse-battery',
        ]);
        $ece = User::query()->where('email', 'ece@beta.test')->sole();
        $ece->forceFill(['email_verified_at' => now()])->save();

        $this->actingAs($ece)->put('/settings/company', $this->payload(['name' => 'Beta Bulk']))->assertSessionHasNoErrors();

        $this->actingAs($ece)->get('/dashboard')->assertSee('Kontrol paneli');
    }

    #[Test]
    public function invalid_values_are_rejected(): void
    {
        $this->actingAs($this->owner)->put('/settings/company', $this->payload([
            'default_locale' => 'xx',
            'default_timezone' => 'Europe/Atlantis',
            'reporting_currency' => 'XAU',
            'mass_unit' => 'm3',
            'volume_unit' => 't',
            'country_code' => 'ZZ',
        ]))->assertSessionHasErrors(['default_locale', 'default_timezone', 'reporting_currency', 'mass_unit', 'volume_unit', 'country_code']);

        $this->assertSame('USD', $this->atlas->fresh()?->reporting_currency);
    }

    #[Test]
    public function only_the_server_resolved_company_can_be_changed(): void
    {
        $rival = Company::factory()->create(['name' => 'Rival']);

        $this->actingAs($this->owner)->put('/settings/company', $this->payload([
            'company_id' => (string) $rival->id,
            'company' => $rival->ulid,
            'ulid' => $rival->ulid,
        ]))->assertSessionHasNoErrors();

        $this->assertSame('Atlas Commodities', $this->atlas->fresh()?->name);
        $this->assertSame('Rival', $rival->fresh()?->name);
        $this->assertSame('USD', $rival->fresh()?->reporting_currency);
    }

    #[Test]
    public function changing_display_units_never_touches_stored_values(): void
    {
        $stored = Quantity::of('18500', UnitOfMeasure::MetricTonne)->toStorage();

        $this->actingAs($this->owner)->put('/settings/company', $this->payload(['mass_unit' => 'lb']));

        $this->assertSame('18500000.000', $stored);
        $this->tenant()->runForCompany($this->atlas->fresh() ?? $this->atlas, function () use ($stored): void {
            $this->assertSame('40,785,518.50 lb', app(QuantityFormatter::class)->format(Quantity::fromStorage($stored, Dimension::Mass), scale: 2, locale: 'en'));
        });
    }
}
