<?php

declare(strict_types=1);

namespace Tests\Feature\Trips;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\Port;
use App\Models\TransportLeg;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CaptureApiTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $field;

    private Operation $operation;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->operation = $this->operationFor($this->atlas);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function operationFor(Company $company): Operation
    {
        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        return $this->tenant()->runForCompany($company, function () use ($coal, $taranto, $iskenderun): Operation {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-'.uniqid(), 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();

            return $operation;
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function load(array $overrides = [], ?User $actor = null, ?Operation $operation = null): TestResponse
    {
        $operation ??= $this->operation;

        return $this->actingAs($actor ?? $this->field)->postJson("/capture-api/operations/{$operation->ulid}/loads", array_merge([
            'client_uuid' => '0b8f3c1e-5d7a-4e2b-9c4d-1a2b3c4d5e6f', 'vehicle' => '34 ZZ 900', 'carrier' => '', 'driver' => '',
            'gross' => '40.000', 'tare' => '15.000', 'net' => '', 'unit' => 't', 'measured_at' => '2026-09-15T10:00', 'ticket_number' => 'P-9',
        ], $overrides));
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function arrive(array $overrides = [], ?User $actor = null): TestResponse
    {
        return $this->actingAs($actor ?? $this->field)->postJson("/capture-api/operations/{$this->operation->ulid}/arrivals", array_merge([
            'client_uuid' => '7e1d2c3b-4a5f-4e6d-8c7b-9a0f1e2d3c4b', 'leg_client_uuid' => '0b8f3c1e-5d7a-4e2b-9c4d-1a2b3c4d5e6f',
            'net' => '24.900', 'unit' => 't', 'measured_at' => '2026-09-15T11:30',
        ], $overrides));
    }

    private function sole(): TransportLeg
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => TransportLeg::query()->with('measurements')->sole());
    }

    #[Test]
    public function bootstrap_describes_the_operation_in_its_port_time_zone(): void
    {
        $this->load()->assertCreated();

        $this->actingAs($this->field)->getJson("/capture-api/operations/{$this->operation->ulid}/bootstrap")
            ->assertOk()
            ->assertJsonPath('operation.id', $this->operation->ulid)
            ->assertJsonPath('operation.timezone', 'Europe/Istanbul')
            ->assertJsonPath('in_transit.0.client_uuid', '0b8f3c1e-5d7a-4e2b-9c4d-1a2b3c4d5e6f')
            ->assertJsonPath('in_transit.0.vehicle', '34 ZZ 900');
    }

    #[Test]
    public function the_offline_page_is_served_to_capturers(): void
    {
        $this->actingAs($this->field)->get("/operations/{$this->operation->ulid}/trips/offline")
            ->assertOk()
            ->assertSee('data-offline-capture', false)
            ->assertSee($this->operation->ulid, false);
    }

    #[Test]
    public function a_replayed_load_returns_the_same_leg_without_duplicating_it(): void
    {
        $first = $this->load()->assertCreated()->assertJsonPath('leg.sequence', 1);
        $this->load()->assertOk()->assertJsonPath('leg.id', $first->json('leg.id'));

        $leg = $this->sole();
        $this->assertSame('0b8f3c1e-5d7a-4e2b-9c4d-1a2b3c4d5e6f', $leg->client_uuid);
        $this->assertCount(1, $leg->measurements);
        // 10:00 entered in Iskenderun (UTC+3).
        $this->assertSame('2026-09-15 07:00:00', $leg->departed_at?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function an_arrival_finds_an_offline_load_by_its_client_uuid_and_replays_safely(): void
    {
        $this->load()->assertCreated();

        $this->arrive()->assertCreated();
        $this->arrive()->assertOk();

        $leg = $this->sole();
        $this->assertSame(LegStatus::Delivered, $leg->status);
        $this->assertCount(2, $leg->measurements);
        $this->assertSame('24900.000', $leg->measurementAt(MeasurementPoint::WeighbridgeDestination)?->quantity_base);
        $this->assertSame('7e1d2c3b-4a5f-4e6d-8c7b-9a0f1e2d3c4b', $leg->measurementAt(MeasurementPoint::WeighbridgeDestination)?->client_uuid);
    }

    #[Test]
    public function an_arrival_can_reference_the_server_leg_id(): void
    {
        $leg = $this->load()->assertCreated()->json('leg.id');

        $this->arrive(['leg_client_uuid' => null, 'leg' => $leg])->assertCreated();
        $this->assertSame(LegStatus::Delivered, $this->sole()->status);
    }

    #[Test]
    public function an_arrival_in_the_same_minute_as_the_load_is_accepted_but_not_one_before_it(): void
    {
        $this->load()->assertCreated();

        $this->arrive(['measured_at' => '2026-09-15T09:59'])->assertUnprocessable()->assertJsonPath('code', 'trips.errors.arrival_before_departure');
        $this->arrive(['measured_at' => '2026-09-15T10:00'])->assertCreated();
    }

    #[Test]
    public function an_arrival_for_a_load_not_yet_synced_is_reported_as_unknown(): void
    {
        $this->arrive()->assertUnprocessable()->assertJsonPath('code', 'leg_unknown');
        $this->assertSame(0, $this->tenant()->runForCompany($this->atlas, fn () => MeasurementEvent::query()->count()));
    }

    #[Test]
    public function business_rule_violations_are_returned_as_json(): void
    {
        $this->load(['net' => '20.000'])->assertUnprocessable()->assertJsonPath('code', 'trips.errors.net_mismatch')
            ->assertJsonValidationErrors('net');
        $this->load(['measured_at' => '2026-09-15T18:00'])->assertUnprocessable()->assertJsonPath('code', 'trips.errors.future');
        $this->load(['client_uuid' => 'not-a-uuid'])->assertUnprocessable()->assertJsonValidationErrors('client_uuid');
        $this->load(['client_uuid' => null])->assertUnprocessable()->assertJsonValidationErrors('client_uuid');

        $this->load()->assertCreated();
        $this->arrive(['client_uuid' => '0b8f3c1e-5d7a-4e2b-9c4d-1a2b3c4d5e6f'])->assertCreated();
        // The same arrival UUID sent for another truck is not silently treated as a replay.
        $this->load(['client_uuid' => '11111111-2222-4333-8444-555555555555', 'vehicle' => '34 ZZ 901'])->assertCreated();
        $this->arrive(['client_uuid' => '0b8f3c1e-5d7a-4e2b-9c4d-1a2b3c4d5e6f', 'leg_client_uuid' => '11111111-2222-4333-8444-555555555555'])
            ->assertUnprocessable()->assertJsonPath('code', 'trips.errors.client_uuid_reused');
    }

    #[Test]
    public function a_client_uuid_of_another_operation_is_not_reused(): void
    {
        $this->load()->assertCreated();
        $other = $this->operationFor($this->atlas);

        $this->load([], null, $other)->assertUnprocessable()->assertJsonPath('code', 'trips.errors.client_uuid_reused');
    }

    #[Test]
    public function unauthenticated_and_unauthorised_calls_get_json_errors(): void
    {
        $this->postJson("/capture-api/operations/{$this->operation->ulid}/loads", [])->assertUnauthorized();
        $this->getJson("/capture-api/operations/{$this->operation->ulid}/bootstrap")->assertUnauthorized();

        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $this->actingAs($executive)->getJson("/capture-api/operations/{$this->operation->ulid}/bootstrap")->assertForbidden();
        $this->load([], $executive)->assertForbidden();
        $this->actingAs($executive)->get("/operations/{$this->operation->ulid}/trips/offline")->assertForbidden();
    }

    #[Test]
    public function other_companies_cannot_reach_the_operation_or_its_legs(): void
    {
        $this->load()->assertCreated();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);

        $this->actingAs($intruder)->getJson("/capture-api/operations/{$this->operation->ulid}/bootstrap")->assertNotFound();
        $this->load(['client_uuid' => (string) Str::uuid()], $intruder)->assertNotFound();
        $this->arrive([], $intruder)->assertNotFound();
        $this->actingAs($intruder)->get("/operations/{$this->operation->ulid}/trips/offline")->assertNotFound();

        // A rival operation cannot pick up this company's leg by its client UUID.
        $rivalOperation = $this->operationFor($rival);
        $this->actingAs($intruder)->postJson("/capture-api/operations/{$rivalOperation->ulid}/arrivals", [
            'client_uuid' => (string) Str::uuid(), 'leg_client_uuid' => '0b8f3c1e-5d7a-4e2b-9c4d-1a2b3c4d5e6f',
            'net' => '1', 'unit' => 't', 'measured_at' => '2026-09-15T11:30',
        ])->assertUnprocessable()->assertJsonPath('code', 'leg_unknown');

        $this->assertSame(LegStatus::InTransit, $this->sole()->status);
    }
}
