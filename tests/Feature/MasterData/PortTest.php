<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Tenancy\Exceptions\CrossTenantWriteAttempt;
use App\Domain\Tenancy\Exceptions\TenantContextMissing;
use App\Domain\Time\Services\TimezoneResolver;
use App\Models\Company;
use App\Models\Port;
use App\Models\User;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class PortTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $operations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(ReferencePortsSeeder::class);
        $this->atlas = Company::factory()->create();
        $this->operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
    }

    private function customPort(Company $company, string $name, ?string $unlocode = null): Port
    {
        return $this->tenant()->runForCompany($company, function () use ($name, $unlocode): Port {
            $port = new Port(['name' => $name, 'unlocode' => $unlocode, 'country_code' => 'TR', 'timezone' => 'Europe/Istanbul']);
            $port->save();

            return $port;
        });
    }

    #[Test]
    public function reference_ports_are_seeded_idempotently_with_time_zones(): void
    {
        $this->seed(ReferencePortsSeeder::class);

        $iskenderun = $this->tenant()->runAsSystem(fn () => Port::query()->where('unlocode', 'TRISK')->sole());
        $this->assertNull($iskenderun->company_id);
        $this->assertSame('Europe/Istanbul', $iskenderun->timezone);
        $this->assertSame(1, $this->tenant()->runAsSystem(fn () => Port::query()->where('unlocode', 'TRISK')->count()));

        foreach ($this->tenant()->runAsSystem(fn () => Port::query()->pluck('timezone')) as $zone) {
            $this->assertTrue(app(TimezoneResolver::class)->isValid($zone), $zone);
        }
    }

    #[Test]
    public function tenants_see_reference_ports_and_only_their_own_custom_ports(): void
    {
        $this->customPort($this->atlas, 'Atlas Private Jetty');
        $this->customPort(Company::factory()->create(), 'Rival Secret Terminal');

        $this->actingAs($this->operations)->get('/ports?q=a')
            ->assertOk()
            ->assertSee('Atlas Private Jetty');
        $this->actingAs($this->operations)->get('/ports?scope=company')
            ->assertSee('Atlas Private Jetty')
            ->assertDontSee('Rival Secret Terminal')
            ->assertDontSee('Iskenderun');
        $this->actingAs($this->operations)->get('/ports?q=Iskenderun')->assertSee('TRISK');
    }

    #[Test]
    public function a_custom_port_is_created_for_the_tenant_with_a_time_zone(): void
    {
        $this->actingAs($this->operations)->post('/ports', [
            'name' => 'Iskenderun Steel Works Jetty',
            'unlocode' => '',
            'country_code' => 'TR',
            'timezone' => 'Europe/Istanbul',
            'latitude' => '36.7012',
            'longitude' => '36.2044',
            'company_id' => Company::factory()->create()->id,
        ])->assertSessionHasNoErrors()->assertRedirect();

        $port = $this->tenant()->runForCompany($this->atlas, fn () => Port::query()->whereNotNull('company_id')->sole());
        $this->assertSame($this->atlas->id, $port->company_id);
        $this->assertSame('36.701200', $port->latitude);
    }

    #[Test]
    public function invalid_or_duplicate_port_data_is_rejected(): void
    {
        $this->actingAs($this->operations)->post('/ports', [
            'name' => 'Bad', 'unlocode' => 'TR1', 'country_code' => 'XX', 'timezone' => 'Mars/Base', 'latitude' => '91',
        ])->assertSessionHasErrors(['unlocode', 'country_code', 'timezone', 'latitude']);

        $this->actingAs($this->operations)->post('/ports', [
            'name' => 'Copy of Iskenderun', 'unlocode' => 'trisk', 'country_code' => 'TR', 'timezone' => 'Europe/Istanbul',
        ])->assertSessionHasErrors(['unlocode' => __('ports.errors.unlocode_exists')]);

        // Another tenant's custom LOCODE does not block us.
        $this->customPort(Company::factory()->create(), 'Rival Jetty', 'TRZZZ');
        $this->actingAs($this->operations)->post('/ports', [
            'name' => 'Our Jetty', 'unlocode' => 'TRZZZ', 'country_code' => 'TR', 'timezone' => 'Europe/Istanbul',
        ])->assertSessionHasNoErrors();
    }

    #[Test]
    public function reference_ports_and_foreign_ports_cannot_be_edited(): void
    {
        $reference = $this->tenant()->runAsSystem(fn () => Port::query()->where('unlocode', 'TRISK')->sole());
        $foreign = $this->customPort(Company::factory()->create(), 'Rival Secret Terminal');
        $own = $this->customPort($this->atlas, 'Atlas Jetty');

        $this->actingAs($this->operations)->get("/ports/{$reference->ulid}")->assertOk()->assertSee(__('ports.reference_notice'));
        $this->actingAs($this->operations)->get("/ports/{$reference->ulid}/edit")->assertForbidden();
        $this->actingAs($this->operations)->put("/ports/{$reference->ulid}", ['name' => 'Hacked', 'country_code' => 'TR', 'timezone' => 'UTC'])->assertForbidden();

        $this->actingAs($this->operations)->get("/ports/{$foreign->ulid}")->assertNotFound();
        $this->actingAs($this->operations)->put("/ports/{$foreign->ulid}", ['name' => 'Hacked', 'country_code' => 'TR', 'timezone' => 'UTC'])->assertNotFound();

        $this->actingAs($this->operations)->get("/ports/{$own->ulid}/edit")->assertOk();
        $this->assertSame('Iskenderun', $reference->fresh()?->name);
    }

    #[Test]
    public function the_model_layer_refuses_tenant_writes_to_global_or_foreign_ports(): void
    {
        $reference = $this->tenant()->runAsSystem(fn () => Port::query()->where('unlocode', 'TRISK')->sole());

        $this->expectException(CrossTenantWriteAttempt::class);
        $this->tenant()->runForCompany($this->atlas, fn () => $reference->update(['name' => 'Tampered']));
    }

    #[Test]
    public function reading_ports_without_a_tenant_fails_closed(): void
    {
        $this->expectException(TenantContextMissing::class);

        Port::query()->count();
    }

    #[Test]
    public function port_events_resolve_to_the_port_time_zone(): void
    {
        $taranto = $this->tenant()->runAsSystem(fn () => Port::query()->where('unlocode', 'ITTAR')->sole());
        $viewer = User::factory()->make(['timezone' => 'Asia/Tokyo']);

        $this->assertSame('Europe/Rome', app(TimezoneResolver::class)->forPortEvent($taranto->timezone, $viewer)->getName());
        $this->actingAs($this->operations)->get("/ports/{$taranto->ulid}")->assertSee('GMT+0');
    }

    #[Test]
    public function viewing_ports_requires_permission(): void
    {
        $finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);

        $this->actingAs($finance)->get('/ports')->assertForbidden();
        $this->actingAs($this->memberWithRole($this->atlas, SystemRole::PortOperator))->post('/ports', ['name' => 'X', 'country_code' => 'TR', 'timezone' => 'UTC'])->assertForbidden();
    }
}
