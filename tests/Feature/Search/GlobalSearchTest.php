<?php

declare(strict_types=1);

namespace Tests\Feature\Search;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Vessel\Enums\VesselType;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use App\Models\Vessel;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * One box for the things people have in their hand at the gate: a plate, a reference, a ship's name.
 * It finds only what the person may already open, and only inside their own company.
 */
final class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->owner = $this->memberWithRole($this->atlas, SystemRole::Owner);

        $this->tenant()->runForCompany($this->atlas, function (): void {
            $vessel = Vessel::query()->create(['name' => 'MV Aurora', 'vessel_type' => VesselType::BulkCarrier, 'imo_number' => '9074729']);

            $operation = new Operation([
                'commodity_id' => Commodity::query()->withoutGlobalScopes()->where('name', 'Steam coal')->sole()->id,
                'load_port_id' => Port::query()->withoutGlobalScopes()->where('unlocode', 'ITTAR')->sole()->id,
                'discharge_port_id' => Port::query()->withoutGlobalScopes()->where('unlocode', 'TRISK')->sole()->id,
            ]);
            $operation->forceFill(['reference' => 'OP-2026-0042', 'vessel_id' => $vessel->id, 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();

            app(RecordTruckLoad::class)($this->owner, $operation, new TruckLoadData(
                vehicle: '31 AL 114',
                reading: WeighbridgeReading::from(null, null, '30', UnitOfMeasure::MetricTonne),
                measuredAt: CarbonImmutable::parse('2026-09-16 06:00', 'UTC'),
            ));
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function a_plate_a_reference_and_a_ships_name_all_find_their_own_thing(): void
    {
        $this->actingAs($this->owner)->get('/search?q=31+AL+114')->assertOk()
            ->assertSee('data-search-group="trips"', false)->assertSee('OP-2026-0042');

        $this->actingAs($this->owner)->get('/search?q=2026-0042')->assertOk()
            ->assertSee('data-search-group="operations"', false)->assertSee('MV Aurora');

        $this->actingAs($this->owner)->get('/search?q=Aurora')->assertOk()
            ->assertSee('data-search-group="vessels"', false)->assertSee('IMO 9074729');

        $this->actingAs($this->owner)->get('/search?q=zzzz')->assertOk()->assertSee('data-search-empty', false);
        $this->actingAs($this->owner)->get('/search?q=a')->assertOk()->assertSee(__('search.hint'));
    }

    #[Test]
    public function search_is_no_way_around_a_permission_or_a_tenant_boundary(): void
    {
        // A field operator may capture trips but has no business with counterparties or invoices.
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get('/search?q=Aurora')->assertOk()
            ->assertDontSee('data-search-group="invoices"', false)
            ->assertDontSee('data-search-group="counterparties"', false);

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get('/search?q=Aurora')->assertOk()
            ->assertDontSee('MV Aurora')
            ->assertSee('data-search-empty', false);
    }
}
