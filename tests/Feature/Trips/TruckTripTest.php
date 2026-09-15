<?php

declare(strict_types=1);

namespace Tests\Feature\Trips;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Logistics\Enums\AssetKind;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Logistics\Services\TripSummary;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Driver;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\Port;
use App\Models\TransportAsset;
use App\Models\TransportLeg;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TruckTripTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $field;

    private Operation $operation;

    private Counterparty $carrier;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->operation = $this->operationFor($this->atlas, OperationStatus::Discharging);
        $this->carrier = $this->tenant()->runForCompany($this->atlas, function (): Counterparty {
            $carrier = Counterparty::factory()->create(['name' => 'Anadolu Lojistik']);
            $assignment = new CounterpartyTypeAssignment;
            $assignment->forceFill(['counterparty_id' => $carrier->id, 'type' => CounterpartyType::Carrier])->save();
            $asset = new TransportAsset(['kind' => AssetKind::Truck, 'identifier' => '31AL101', 'display_identifier' => '31 AL 101', 'carrier_id' => $carrier->id]);
            $asset->save();

            return $carrier;
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function operationFor(Company $company, OperationStatus $status): Operation
    {
        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        return $this->tenant()->runForCompany($company, function () use ($coal, $taranto, $iskenderun, $status): Operation {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-'.uniqid(), 'status' => $status, 'status_changed_at' => now()])->save();

            return $operation;
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function load(array $overrides = [], ?User $actor = null, ?Operation $operation = null): TestResponse
    {
        $operation ??= $this->operation;

        return $this->actingAs($actor ?? $this->field)->post("/operations/{$operation->ulid}/trips", array_merge([
            'vehicle' => '31-al-101', 'gross' => '46.320', 'tare' => '14.180', 'unit' => 't',
            'measured_at' => '2026-09-15T10:05', 'ticket_number' => 'P-0001', 'seals' => 'S123, S124',
        ], $overrides));
    }

    private function arrive(TransportLeg $leg, array $overrides = [], ?User $actor = null): TestResponse
    {
        return $this->actingAs($actor ?? $this->field)->post("/trips/{$leg->ulid}/arrival", array_merge([
            'gross' => '46.100', 'tare' => '14.180', 'unit' => 't', 'measured_at' => '2026-09-15T11:40', 'ticket_number' => 'D-0001',
        ], $overrides));
    }

    private function legs(): Collection
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => TransportLeg::query()->with('measurements')->orderBy('sequence')->get());
    }

    #[Test]
    public function a_loaded_truck_creates_a_leg_and_a_port_weighbridge_measurement(): void
    {
        $this->load()->assertSessionHasNoErrors()->assertRedirect("/operations/{$this->operation->ulid}/trips/capture");

        $leg = $this->legs()->sole();
        $this->assertSame(1, $leg->sequence);
        $this->assertSame(LegStatus::InTransit, $leg->status);
        $this->assertSame('31AL101', $leg->vehicle_identifier);
        $this->assertNotNull($leg->asset_id);
        $this->assertSame($this->carrier->id, $leg->carrier_id);
        $this->assertSame(['S123', 'S124'], $leg->seal_numbers);
        // 10:05 in Iskenderun (UTC+3).
        $this->assertSame('2026-09-15 07:05:00', $leg->departed_at?->format('Y-m-d H:i:s'));

        $out = $leg->measurementAt(MeasurementPoint::WeighbridgePort);
        $this->assertNotNull($out);
        $this->assertSame('32140.000', $out->quantity_base);
        $this->assertSame('46320.000', $out->gross_base);
        $this->assertSame('14180.000', $out->tare_base);
        $this->assertSame('32.140000', $out->original_value);
        $this->assertSame('t', $out->original_unit);
    }

    #[Test]
    public function an_unknown_plate_is_accepted_as_captured(): void
    {
        $this->load(['vehicle' => '34 ZZ 999'])->assertSessionHasNoErrors();

        $leg = $this->legs()->sole();
        $this->assertNull($leg->asset_id);
        $this->assertSame('34ZZ999', $leg->vehicle_identifier);
        $this->actingAs($this->field)->get("/operations/{$this->operation->ulid}/trips")->assertSee(__('trips.unmatched_vehicle'));
    }

    #[Test]
    public function weighbridge_readings_must_be_consistent(): void
    {
        $this->load(['net' => '32.000'])->assertSessionHasErrors(['net' => __('trips.errors.net_mismatch')]);
        $this->load(['gross' => '10', 'tare' => '14'])->assertSessionHasErrors(['gross' => __('trips.errors.gross_tare')]);
        $this->load(['tare' => ''])->assertSessionHasErrors(['net' => __('trips.errors.reading_incomplete')]);
        $this->load(['unit' => 'm3'])->assertSessionHasErrors('unit');
        $this->load(['measured_at' => '2026-09-15T18:00'])->assertSessionHasErrors(['measured_at' => __('trips.errors.future')]);
        $this->load(['gross' => '', 'tare' => '', 'net' => '31.5'])->assertSessionHasNoErrors();

        $this->assertSame('31500.000', $this->legs()->sole()->measurementAt(MeasurementPoint::WeighbridgePort)?->quantity_base);
    }

    #[Test]
    public function trips_are_only_recorded_while_the_operation_is_open_for_them(): void
    {
        $planned = $this->operationFor($this->atlas, OperationStatus::Planned);
        $this->load(operation: $planned)->assertSessionHasErrors(['vehicle' => __('trips.errors.operation_not_open')]);
    }

    #[Test]
    public function retried_captures_with_the_same_client_uuid_are_idempotent(): void
    {
        $uuid = (string) Str::uuid();

        $this->load(['client_uuid' => $uuid])->assertSessionHasNoErrors();
        $this->load(['client_uuid' => $uuid])->assertSessionHasNoErrors();
        $this->assertCount(1, $this->legs());

        $other = $this->operationFor($this->atlas, OperationStatus::Discharging);
        $this->load(['client_uuid' => $uuid], operation: $other)->assertSessionHasErrors(['client_uuid' => __('trips.errors.client_uuid_reused')]);
    }

    #[Test]
    public function arrival_completes_the_leg_and_the_summary_reflects_current_non_cancelled_figures(): void
    {
        $this->load()->assertSessionHasNoErrors();
        $this->load(['vehicle' => '31 AL 102', 'ticket_number' => 'P-0002', 'gross' => '45', 'tare' => '14'])->assertSessionHasNoErrors();
        $this->load(['vehicle' => '31 AL 103', 'ticket_number' => 'P-0003', 'gross' => '44', 'tare' => '14'])->assertSessionHasNoErrors();
        [$first, $second, $third] = $this->legs()->all();

        $this->arrive($first, ['measured_at' => '2026-09-15T09:00'])->assertSessionHasErrors(['measured_at' => __('trips.errors.arrival_before_departure')]);
        $this->arrive($first)->assertSessionHasNoErrors();
        $this->arrive($first)->assertSessionHasErrors(['leg' => __('trips.errors.leg_not_in_transit')]);

        $manager = $this->memberWithRole($this->atlas, SystemRole::LogisticsCoordinator);
        $this->actingAs($manager)->post("/trips/{$third->ulid}/cancel", ['reason' => 'Truck broke down before gate'])->assertSessionHasNoErrors();

        $first = $this->legs()->first();
        $this->assertSame(LegStatus::Delivered, $first->status);
        // Destination 46,100 − 14,180 = 31,920 kg; 31,920 − 32,140 = −220 kg
        $this->assertSame('-220.000', $first->variance(MeasurementPoint::WeighbridgePort, MeasurementPoint::WeighbridgeDestination)?->toStorage());

        $summary = $this->tenant()->runForCompany($this->atlas, fn () => app(TripSummary::class)->for($this->operation));
        $this->assertSame(3, $summary['legs']);
        $this->assertSame(1, $summary['in_transit']);
        $this->assertSame(1, $summary['delivered']);
        $this->assertSame(1, $summary['cancelled']);
        $this->assertSame('63140.000', $summary['port_net']->toStorage());           // 32,140 + 31,000 (cancelled excluded)
        $this->assertSame('32140.000', $summary['port_net_delivered']->toStorage());
        $this->assertSame('31920.000', $summary['destination_net_delivered']->toStorage());
        $this->assertSame('Truck broke down before gate', $this->auditEntries(AuditEvent::TransportLegCancelled)->sole()->reason);
        $this->assertSame(LegStatus::InTransit, $second->fresh()?->status);
    }

    #[Test]
    public function corrections_supersede_measurements_with_a_reason_and_require_trip_management(): void
    {
        $this->load()->assertSessionHasNoErrors();
        $leg = $this->legs()->sole();
        $out = $leg->measurementAt(MeasurementPoint::WeighbridgePort);
        $this->assertNotNull($out);

        $this->actingAs($this->field)->post("/measurements/{$out->ulid}/supersede", ['gross' => '46.300', 'tare' => '14.180', 'unit' => 't', 'reason' => 'Ticket misread'])->assertForbidden();

        $manager = $this->memberWithRole($this->atlas, SystemRole::LogisticsCoordinator);
        $this->actingAs($manager)->post("/measurements/{$out->ulid}/supersede", ['gross' => '46.300', 'tare' => '14.180', 'unit' => 't'])->assertSessionHasErrors('reason');
        $this->actingAs($manager)->post("/measurements/{$out->ulid}/supersede", ['gross' => '46.300', 'tare' => '14.180', 'unit' => 't', 'reason' => 'Ticket misread: 46,300 not 46,320'])->assertSessionHasNoErrors();

        $measurements = $this->tenant()->runForCompany($this->atlas, fn () => MeasurementEvent::query()->orderBy('id')->get());
        $this->assertCount(2, $measurements);
        $this->assertNotNull($measurements[0]->superseded_at);
        $this->assertSame($measurements[1]->id, $measurements[0]->superseded_by_id);
        $this->assertNull($measurements[1]->superseded_at);
        $this->assertSame('32120.000', $measurements[1]->quantity_base);
        $this->assertSame('32120.000', $this->tenant()->runForCompany($this->atlas, fn () => app(TripSummary::class)->for($this->operation))['port_net']->toStorage());

        $audit = $this->auditEntries(AuditEvent::MeasurementSuperseded)->sole();
        $this->assertSame('32140.000', $audit->old_values['quantity_base'] ?? null);
        $this->actingAs($manager)->post("/measurements/{$out->ulid}/supersede", ['net' => '1', 'unit' => 't', 'reason' => 'second try on old one'])
            ->assertSessionHasErrors(['measurement' => __('trips.errors.already_superseded')]);
    }

    #[Test]
    public function trips_of_other_companies_cannot_be_seen_or_touched(): void
    {
        $rival = Company::factory()->create();
        $rivalField = $this->memberWithRole($rival, SystemRole::FieldOperator);
        $rivalOperation = $this->operationFor($rival, OperationStatus::Discharging);
        $this->load(['vehicle' => '34 SECRET 1'], $rivalField, $rivalOperation)->assertSessionHasNoErrors();
        $foreignLeg = $this->tenant()->runForCompany($rival, fn () => TransportLeg::query()->with('measurements')->sole());
        $foreignMeasurement = $foreignLeg->measurements->first();
        $rivalDriver = $this->tenant()->runForCompany($rival, function (): Driver {
            $driver = new Driver;
            $driver->forceFill(['full_name' => 'Rival Driver'])->save();

            return $driver;
        });

        $this->actingAs($this->field)->get("/operations/{$rivalOperation->ulid}/trips")->assertNotFound();
        $this->load(operation: $rivalOperation)->assertNotFound();
        $this->arrive($foreignLeg)->assertNotFound();
        $manager = $this->memberWithRole($this->atlas, SystemRole::LogisticsCoordinator);
        $this->actingAs($manager)->post("/trips/{$foreignLeg->ulid}/cancel", ['reason' => 'sabotage attempt'])->assertNotFound();
        $this->actingAs($manager)->post("/measurements/{$foreignMeasurement->ulid}/supersede", ['net' => '1', 'unit' => 't', 'reason' => 'sabotage attempt'])->assertNotFound();
        $this->load(['driver' => $rivalDriver->ulid])->assertSessionHasErrors('driver');

        $this->actingAs($this->field)->get("/operations/{$this->operation->ulid}/trips?q=34SECRET")->assertOk()->assertDontSee('34 SECRET 1');
        $this->assertSame(LegStatus::InTransit, $this->tenant()->runForCompany($rival, fn () => $foreignLeg->fresh()?->status));
    }

    #[Test]
    public function trip_permissions_apply(): void
    {
        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);

        $this->actingAs($this->field)->get("/operations/{$this->operation->ulid}/trips")->assertOk();
        $this->actingAs($this->field)->get("/operations/{$this->operation->ulid}/trips/capture")->assertOk()->assertSee(__('trips.load.title'));
        $this->actingAs($executive)->get("/operations/{$this->operation->ulid}/trips")->assertForbidden();
        $this->load(actor: $finance)->assertForbidden();
    }
}
