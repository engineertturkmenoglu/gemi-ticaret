<?php

declare(strict_types=1);

namespace Tests\Feature\Logistics;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Driver;
use App\Models\TransportAsset;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class FleetTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $logistics;

    private Counterparty $carrier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->atlas = Company::factory()->create(['mass_unit' => UnitOfMeasure::MetricTonne]);
        $this->logistics = $this->memberWithRole($this->atlas, SystemRole::LogisticsCoordinator);
        $this->carrier = $this->counterparty($this->atlas, 'Anadolu Lojistik', CounterpartyType::Carrier);
    }

    private function counterparty(Company $company, string $name, CounterpartyType $type): Counterparty
    {
        return $this->tenant()->runForCompany($company, function () use ($name, $type): Counterparty {
            $counterparty = Counterparty::factory()->create(['name' => $name]);
            $assignment = new CounterpartyTypeAssignment;
            $assignment->forceFill(['counterparty_id' => $counterparty->id, 'type' => $type])->save();

            return $counterparty;
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function storeAsset(array $overrides = [], ?User $actor = null): TestResponse
    {
        return $this->actingAs($actor ?? $this->logistics)->post('/logistics/assets', array_merge([
            'kind' => 'truck', 'identifier' => '31 ABC 123', 'carrier' => $this->carrier->ulid,
            'capacity' => '32', 'tare' => '14.5', 'unit' => 't',
        ], $overrides));
    }

    #[Test]
    public function assets_are_stored_with_normalized_identifiers_and_masses_in_kilograms(): void
    {
        $this->storeAsset()->assertSessionHasNoErrors()->assertRedirect('/logistics/assets');

        $asset = $this->tenant()->runForCompany($this->atlas, fn () => TransportAsset::query()->sole());
        $this->assertSame('31ABC123', $asset->identifier);
        $this->assertSame('31 ABC 123', $asset->display_identifier);
        $this->assertSame('32000.000', $asset->capacity_kg);
        $this->assertSame('14500.000', $asset->tare_kg);

        // The same plate written differently is the same truck.
        $this->storeAsset(['identifier' => '31-abc-123'])->assertSessionHasErrors(['identifier' => __('logistics.errors.identifier_exists')]);
        // A trailer may share the number of a truck.
        $this->storeAsset(['kind' => 'trailer', 'identifier' => '31ABC123', 'capacity' => '', 'tare' => ''])->assertSessionHasNoErrors();

        $this->actingAs($this->logistics)->get('/logistics/assets?q=31abc')->assertOk()->assertSee('31 ABC 123')->assertSee('32.0 t');
    }

    #[Test]
    public function asset_rules_are_enforced(): void
    {
        $supplier = $this->counterparty($this->atlas, 'Mediterranean Coal', CounterpartyType::Supplier);
        $foreignCarrier = $this->counterparty(Company::factory()->create(), 'Rival Carrier', CounterpartyType::Carrier);

        $this->storeAsset(['carrier' => $supplier->ulid])->assertSessionHasErrors(['carrier' => __('logistics.errors.not_a_carrier')]);
        $this->storeAsset(['carrier' => $foreignCarrier->ulid])->assertSessionHasErrors('carrier');
        $this->storeAsset(['tare' => '40'])->assertSessionHasErrors(['tare' => __('logistics.errors.tare_exceeds_capacity')]);
        $this->storeAsset(['kind' => 'container', 'identifier' => 'CSQU3054384'])->assertSessionHasErrors(['identifier' => __('logistics.errors.container_number')]);
        $this->storeAsset(['kind' => 'container', 'identifier' => 'CSQU 305438 3', 'capacity' => '', 'tare' => ''])->assertSessionHasNoErrors();

        // Another company may register the same plate for its own fleet.
        $rival = Company::factory()->create();
        $this->storeAsset(['carrier' => '', 'capacity' => '', 'tare' => ''], $this->memberWithRole($rival, SystemRole::LogisticsCoordinator))->assertSessionHasNoErrors();
    }

    #[Test]
    public function national_ids_are_never_stored_or_audited_in_clear(): void
    {
        $this->actingAs($this->logistics)->post('/logistics/drivers', [
            'full_name' => 'Mehmet Yılmaz', 'carrier' => $this->carrier->ulid, 'phone' => '+905321112233',
            'license_number' => 'B-778899', 'national_id' => '12345678950',
        ])->assertSessionHasNoErrors();

        $driver = $this->tenant()->runForCompany($this->atlas, fn () => Driver::query()->sole());
        $this->assertSame('8950', $driver->national_id_last4);
        $this->assertSame(64, strlen((string) $driver->national_id_hash));

        $row = json_encode(DB::table('drivers')->where('id', $driver->id)->first());
        $this->assertStringNotContainsString('12345678950', (string) $row);

        $trail = $this->tenant()->runAsSystem(fn () => AuditLog::query()->get()->toJson());
        foreach (['12345678950', 'Mehmet Yılmaz', '+905321112233', 'B-778899', (string) $driver->national_id_hash] as $personal) {
            $this->assertStringNotContainsString($personal, $trail);
        }

        // Same person again (formatted differently) is recognised without storing the number.
        $this->actingAs($this->logistics)->post('/logistics/drivers', ['full_name' => 'M. Yilmaz', 'national_id' => '123 456 789 50'])
            ->assertSessionHasErrors(['national_id' => __('logistics.errors.driver_exists')]);

        // Updating without re-entering the ID keeps the stored fingerprint.
        $this->actingAs($this->logistics)->put("/logistics/drivers/{$driver->ulid}", ['full_name' => 'Mehmet Yılmaz', 'phone' => '+905320000000'])->assertSessionHasNoErrors();
        $this->assertSame('8950', $driver->fresh()?->national_id_last4);
    }

    #[Test]
    public function drivers_can_be_anonymized_and_then_no_longer_edited(): void
    {
        $this->actingAs($this->logistics)->post('/logistics/drivers', ['full_name' => 'Ali Kaya', 'phone' => '+905551234567', 'national_id' => '10000000146'])->assertSessionHasNoErrors();
        $driver = $this->tenant()->runForCompany($this->atlas, fn () => Driver::query()->sole());

        $this->actingAs($this->logistics)->post("/logistics/drivers/{$driver->ulid}/anonymize")->assertRedirect('/logistics/drivers');

        $driver->refresh();
        $this->assertTrue($driver->isAnonymized());
        $this->assertNull($driver->phone);
        $this->assertNull($driver->national_id_hash);
        $this->actingAs($this->logistics)->get('/logistics/drivers')->assertDontSee('Ali Kaya')->assertSee(__('logistics.drivers.anonymized_name'));
        $this->actingAs($this->logistics)->get("/logistics/drivers/{$driver->ulid}/edit")->assertForbidden();

        // The erased identity no longer blocks registering the person again.
        $this->actingAs($this->logistics)->post('/logistics/drivers', ['full_name' => 'Ali Kaya', 'national_id' => '10000000146'])->assertSessionHasNoErrors();
    }

    #[Test]
    public function fleet_records_of_other_companies_do_not_exist_for_us(): void
    {
        $rival = Company::factory()->create();
        $rivalLogistics = $this->memberWithRole($rival, SystemRole::LogisticsCoordinator);
        $this->storeAsset(['identifier' => '34 SECRET 99', 'carrier' => '', 'capacity' => '', 'tare' => ''], $rivalLogistics)->assertSessionHasNoErrors();
        $this->actingAs($rivalLogistics)->post('/logistics/drivers', ['full_name' => 'Rival Secret Driver'])->assertSessionHasNoErrors();
        [$asset, $driver] = $this->tenant()->runForCompany($rival, fn () => [TransportAsset::query()->sole(), Driver::query()->sole()]);

        $this->actingAs($this->logistics)->get('/logistics/assets')->assertDontSee('34 SECRET 99');
        $this->actingAs($this->logistics)->get('/logistics/drivers')->assertDontSee('Rival Secret Driver');
        $this->actingAs($this->logistics)->get("/logistics/assets/{$asset->ulid}/edit")->assertNotFound();
        $this->actingAs($this->logistics)->put("/logistics/assets/{$asset->ulid}", ['kind' => 'truck', 'identifier' => 'X1', 'unit' => 't'])->assertNotFound();
        $this->actingAs($this->logistics)->put("/logistics/drivers/{$driver->ulid}", ['full_name' => 'Hijacked'])->assertNotFound();
        $this->actingAs($this->logistics)->post("/logistics/drivers/{$driver->ulid}/anonymize")->assertNotFound();

        $this->assertSame('Rival Secret Driver', $this->tenant()->runAsSystem(fn () => $driver->fresh()?->full_name));
    }

    #[Test]
    public function logistics_permissions_apply(): void
    {
        $finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $auditor = $this->memberWithRole($this->atlas, SystemRole::Auditor);

        $this->actingAs($finance)->get('/logistics/assets')->assertForbidden();
        $this->actingAs($field)->get('/logistics/drivers')->assertForbidden();
        $this->actingAs($auditor)->get('/logistics/assets')->assertOk()->assertDontSee(__('logistics.assets.new'));
        $this->storeAsset(actor: $auditor)->assertForbidden();
    }
}
