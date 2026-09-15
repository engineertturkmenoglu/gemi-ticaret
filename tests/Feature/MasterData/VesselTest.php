<?php

declare(strict_types=1);

namespace Tests\Feature\MasterData;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Vessel\Contracts\VesselDataProviderInterface;
use App\Domain\Vessel\DTOs\VesselParticulars;
use App\Domain\Vessel\Enums\VesselType;
use App\Domain\Vessel\ValueObjects\ImoNumber;
use App\Models\Company;
use App\Models\User;
use App\Models\Vessel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class VesselTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $operations;

    protected function setUp(): void
    {
        parent::setUp();

        $this->atlas = Company::factory()->create(['mass_unit' => UnitOfMeasure::MetricTonne]);
        $this->operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'name' => 'MV Aurora',
            'vessel_type' => 'bulk_carrier',
            'imo_number' => 'IMO 9074729',
            'flag_country_code' => 'MT',
            'year_built' => '2012',
            'deadweight' => '56500',
            'deadweight_unit' => 't',
        ], $overrides);
    }

    private function vessel(Company $company, string $name, ?string $imo = null, array $attributes = []): Vessel
    {
        return $this->tenant()->runForCompany($company, function () use ($name, $imo, $attributes): Vessel {
            $vessel = new Vessel(['name' => $name, 'imo_number' => $imo, 'vessel_type' => VesselType::BulkCarrier, ...$attributes]);
            $vessel->save();

            return $vessel;
        });
    }

    #[Test]
    public function a_vessel_is_created_with_deadweight_normalized_to_kilograms(): void
    {
        $this->actingAs($this->operations)->post('/vessels', $this->payload())->assertSessionHasNoErrors()->assertRedirect();

        $vessel = $this->tenant()->runForCompany($this->atlas, fn () => Vessel::query()->sole());
        $this->assertSame('9074729', $vessel->imo_number);
        $this->assertSame('56500000.000', $vessel->deadweight_kg);
        $this->assertSame(VesselType::BulkCarrier, $vessel->vessel_type);
        $this->assertCount(1, $this->auditEntries(AuditEvent::ModelCreated)->where('subject_type', 'vessel'));

        $this->actingAs($this->operations)->get("/vessels/{$vessel->ulid}")->assertOk()->assertSee('56,500.000 t')->assertSee('Malta');
    }

    #[Test]
    public function deadweight_entered_in_another_unit_is_converted_exactly(): void
    {
        $this->actingAs($this->operations)->post('/vessels', $this->payload(['deadweight' => '55000', 'deadweight_unit' => 'lt']))->assertSessionHasNoErrors();

        // 55,000 LT × 1016.0469088 kg = 55,882,579.984 kg (bc)
        $this->assertSame('55882579.984', $this->tenant()->runForCompany($this->atlas, fn () => Vessel::query()->sole()->deadweight_kg));
    }

    #[Test]
    public function imo_numbers_are_validated_and_unique_per_company(): void
    {
        $this->actingAs($this->operations)->post('/vessels', $this->payload(['imo_number' => '9074728']))
            ->assertSessionHasErrors(['imo_number' => __('vessels.errors.invalid_imo')]);
        $this->actingAs($this->operations)->post('/vessels', $this->payload(['mmsi' => '12345', 'year_built' => '1800']))
            ->assertSessionHasErrors(['mmsi', 'year_built']);

        $this->vessel(Company::factory()->create(), 'Rival Aurora', '9074729');
        $this->actingAs($this->operations)->post('/vessels', $this->payload())->assertSessionHasNoErrors();
        $this->actingAs($this->operations)->post('/vessels', $this->payload(['name' => 'Duplicate']))
            ->assertSessionHasErrors(['imo_number' => __('vessels.errors.imo_exists')]);
    }

    #[Test]
    public function another_companys_vessel_is_not_found(): void
    {
        $foreign = $this->vessel(Company::factory()->create(), 'Rival Secret Vessel', '9074729');

        $this->actingAs($this->operations)->get('/vessels')->assertDontSee('Rival Secret Vessel');
        $this->actingAs($this->operations)->get("/vessels/{$foreign->ulid}")->assertNotFound();
        $this->actingAs($this->operations)->put("/vessels/{$foreign->ulid}", $this->payload(['imo_number' => '']))->assertNotFound();
        $this->actingAs($this->operations)->post("/vessels/{$foreign->ulid}/fetch-particulars")->assertNotFound();
    }

    #[Test]
    public function without_a_provider_the_fetch_feature_is_absent(): void
    {
        $vessel = $this->vessel($this->atlas, 'MV Aurora', '9074729');

        $this->actingAs($this->operations)->get("/vessels/{$vessel->ulid}")->assertOk()->assertDontSee(__('vessels.fetch'));
        $this->actingAs($this->operations)->post("/vessels/{$vessel->ulid}/fetch-particulars")->assertNotFound();
    }

    #[Test]
    public function a_provider_fills_only_empty_fields_and_the_change_is_audited(): void
    {
        $this->app->instance(VesselDataProviderInterface::class, new class implements VesselDataProviderInterface
        {
            public function isAvailable(): bool
            {
                return true;
            }

            public function lookupByImo(ImoNumber $imo): ?VesselParticulars
            {
                return new VesselParticulars(
                    source: 'Test registry',
                    name: 'PROVIDER NAME',
                    flagCountryCode: 'LR',
                    mmsi: '636012345',
                    yearBuilt: 2011,
                    deadweight: Quantity::of('56480', UnitOfMeasure::MetricTonne),
                );
            }
        });

        $vessel = $this->vessel($this->atlas, 'MV Aurora', '9074729', ['flag_country_code' => 'MT']);

        $this->actingAs($this->operations)->get("/vessels/{$vessel->ulid}")->assertSee(__('vessels.fetch'));
        $this->actingAs($this->operations)->post("/vessels/{$vessel->ulid}/fetch-particulars")
            ->assertSessionHas('status', trans_choice('vessels.flash.fetched', 3, ['count' => 3]));

        $vessel->refresh();
        $this->assertSame('MV Aurora', $vessel->name);
        $this->assertSame('MT', $vessel->flag_country_code);
        $this->assertSame('636012345', $vessel->mmsi);
        $this->assertSame(2011, $vessel->year_built);
        $this->assertSame('56480000.000', $vessel->deadweight_kg);
        $this->assertSame('Test registry', $vessel->particulars_source);

        $entry = $this->auditEntries(AuditEvent::ModelUpdated)->where('subject_type', 'vessel')->sole();
        $this->assertSame('636012345', $entry->new_values['mmsi'] ?? null);
    }

    #[Test]
    public function managing_vessels_requires_permission(): void
    {
        $finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);
        $port = $this->memberWithRole($this->atlas, SystemRole::PortOperator);

        $this->actingAs($finance)->get('/vessels')->assertForbidden();
        $this->actingAs($port)->get('/vessels')->assertOk();
        $this->actingAs($port)->post('/vessels', $this->payload())->assertForbidden();
    }
}
