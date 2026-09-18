<?php

declare(strict_types=1);

namespace Tests\Feature\Logistics;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Logistics\Actions\RecordTruckArrival;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckArrivalData;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\Exceptions\InvalidTrip;
use App\Domain\Logistics\Services\CargoChainReport;
use App\Domain\Logistics\Services\TripSummary;
use App\Domain\Logistics\ValueObjects\CargoChain;
use App\Domain\Logistics\ValueObjects\CargoChainLink;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Actions\AttachVesselToOperation;
use App\Domain\Operation\Actions\DetachVesselFromOperation;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Exceptions\InvalidOperation;
use App\Domain\Operation\Services\OperationProgressReport;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Vessel\Enums\VesselType;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Operation;
use App\Models\OperationVessel;
use App\Models\Port;
use App\Models\TransportLeg;
use App\Models\User;
use App\Models\Vessel;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A cargo discharged from three ships into the same yard is one operation with three parcels. Every
 * truck says which ship it came off, so ship → truck → destination is followed per vessel and the
 * split always adds up to the operation's own totals.
 */
final class PerVesselChainTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $owner;

    private Operation $operation;

    private OperationVessel $aurora;

    private OperationVessel $ege;

    private Counterparty $carrier;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->owner = $this->memberWithRole($this->atlas, SystemRole::Owner);

        $this->tenant()->runForCompany($this->atlas, function (): void {
            $this->operation = $this->operationFor(OperationStatus::Discharging);

            $attach = app(AttachVesselToOperation::class);
            $this->aurora = $attach($this->owner, $this->operation, $this->vessel('MV Aurora', '9074729'));
            $this->ege = $attach($this->owner, $this->operation, $this->vessel('MV Ege Trader', '9302152'));

            $this->carrier = Counterparty::factory()->create(['name' => 'Anadolu Lojistik']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $this->carrier->id, 'type' => CounterpartyType::Carrier])->save();

            // Each ship's own bill of lading: 12,000 t off the Aurora, 6,500 t off the Ege.
            $this->bl($this->aurora, '12000');
            $this->bl($this->ege, '6500');
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function operationFor(OperationStatus $status): Operation
    {
        [$coal, $taranto, $iskenderun] = [
            Commodity::query()->withoutGlobalScopes()->where('name', 'Steam coal')->sole(),
            Port::query()->withoutGlobalScopes()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->withoutGlobalScopes()->where('unlocode', 'TRISK')->sole(),
        ];

        $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
        $operation->forceFill(['reference' => 'OP-'.uniqid(), 'status' => $status, 'status_changed_at' => now()])->save();

        return $operation;
    }

    private function vessel(string $name, ?string $imo): Vessel
    {
        return Vessel::query()->create(['name' => $name, 'vessel_type' => VesselType::BulkCarrier, 'imo_number' => $imo]);
    }

    private function bl(OperationVessel $parcel, string $tonnes): void
    {
        app(RecordVesselFigure::class)($this->owner, $this->operation, new VesselFigureData(
            kind: VesselFigureKind::BillOfLading,
            quantity: $tonnes,
            unit: UnitOfMeasure::MetricTonne,
            measuredAt: CarbonImmutable::parse('2026-09-10 08:00', 'UTC'),
            confidence: DataConfidence::Confirmed,
            operationVessel: $parcel,
        ));
    }

    /**
     * One truck: weighed out of a ship's hold and, when $arrived is given, weighed in at the site.
     */
    private function truck(?OperationVessel $parcel, string $plate, string $out, ?string $arrived = null, ?Operation $operation = null): TransportLeg
    {
        $operation ??= $this->operation;

        return $this->tenant()->runForCompany($this->atlas, function () use ($parcel, $plate, $out, $arrived, $operation): TransportLeg {
            $leg = app(RecordTruckLoad::class)($this->owner, $operation, new TruckLoadData(
                vehicle: $plate,
                reading: WeighbridgeReading::from(null, null, $out, UnitOfMeasure::MetricTonne),
                measuredAt: CarbonImmutable::parse('2026-09-16 06:00', 'UTC'),
                carrier: $this->carrier,
                operationVessel: $parcel,
            ));

            if ($arrived !== null) {
                $leg = app(RecordTruckArrival::class)($this->owner, $leg, new TruckArrivalData(
                    reading: WeighbridgeReading::from(null, null, $arrived, UnitOfMeasure::MetricTonne),
                    measuredAt: CarbonImmutable::parse('2026-09-16 11:00', 'UTC'),
                ));
            }

            return $leg;
        });
    }

    private function chain(): CargoChain
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => app(CargoChainReport::class)->for($this->operation->fresh()));
    }

    private function link(string $parcelUlid): CargoChainLink
    {
        foreach ($this->chain()->links as $link) {
            if ($link->parcelUlid === $parcelUlid) {
                return $link;
            }
        }

        throw new \RuntimeException('No chain link for '.$parcelUlid);
    }

    #[Test]
    public function a_trip_off_one_of_several_vessels_must_say_which(): void
    {
        $this->expectException(InvalidTrip::class);

        try {
            $this->truck(null, '31 AL 999', '30');
        } catch (InvalidTrip $e) {
            $this->assertSame('vessel', $e->field);
            $this->assertSame('trips.errors.vessel_required', $e->translationKey);

            throw $e;
        }
    }

    #[Test]
    public function one_vessel_on_an_operation_needs_no_choosing(): void
    {
        [$single, $parcel] = $this->tenant()->runForCompany($this->atlas, function (): array {
            $operation = $this->operationFor(OperationStatus::Discharging);

            return [$operation, app(AttachVesselToOperation::class)($this->owner, $operation, $this->vessel('MV Levant Star', '9321483'))];
        });

        $leg = $this->truck(null, '31 AL 101', '30', operation: $single);

        $this->assertSame($parcel->id, $leg->operation_vessel_id, 'The only vessel is the one the truck came off.');
    }

    #[Test]
    public function a_vessel_of_another_operation_cannot_take_this_operations_trips(): void
    {
        $stranger = $this->tenant()->runForCompany($this->atlas, function (): OperationVessel {
            $other = $this->operationFor(OperationStatus::Discharging);

            return app(AttachVesselToOperation::class)($this->owner, $other, $this->vessel('MV Levant Star', '9321483'));
        });

        $this->expectException(InvalidTrip::class);
        $this->expectExceptionMessage('trips.errors.vessel_not_on_operation');

        $this->truck($stranger, '31 AL 102', '30');
    }

    #[Test]
    public function the_chain_splits_the_tonnage_per_vessel_and_still_adds_up(): void
    {
        $this->truck($this->aurora, '31 AL 114', '30.2', '29.8');
        $this->truck($this->aurora, '31 AL 118', '31', '31');
        $this->truck($this->aurora, '31 AL 120', '30', null);
        $this->truck($this->ege, '31 AL 205', '28.5', '28.1');

        $aurora = $this->link($this->aurora->ulid);
        $ege = $this->link($this->ege->ulid);

        $this->assertSame('12000000.000', $aurora->reference?->toStorage(), 'Her own bill of lading, not the operation\'s.');
        $this->assertSame('6500000.000', $ege->reference?->toStorage());
        $this->assertSame('91200.000', $aurora->portNet->toStorage(), '30.2 + 31 + 30 t out of her hold.');
        $this->assertSame('28500.000', $ege->portNet->toStorage());

        // Truck → destination only counts delivered trucks; the one still in transit has no arrival.
        $this->assertSame('-400.000', $aurora->truckToSite()->toStorage(), '−0.4 t on the two delivered trucks.');
        $this->assertSame('-400.000', $ege->truckToSite()->toStorage());
        $this->assertSame(3, $aurora->legs);
        $this->assertSame(1, $aurora->inTransit);

        // Ship → truck: how far the trucks are from what the ship was credited with.
        $this->assertSame('-11908800.000', $aurora->shipToTruck()?->toStorage(), '91.2 t weighed against 12,000 t on the BL.');

        $chain = $this->chain();
        $summary = $this->tenant()->runForCompany($this->atlas, fn () => app(TripSummary::class)->for($this->operation->fresh()));

        $this->assertSame($summary['port_net']->toStorage(), $chain->portNet()->toStorage(), 'The split adds up to the operation.');
        $this->assertSame($summary['destination_net_delivered']->toStorage(), $chain->destinationNetDelivered()->toStorage());
        $this->assertSame('18500000.000', $chain->reference()?->toStorage(), '12,000 + 6,500 t.');
        $this->assertTrue($chain->hasSeveralVessels());
        $this->assertFalse($chain->hasUnassigned());
    }

    #[Test]
    public function the_operations_own_figure_is_every_ships_papers_added_up(): void
    {
        $progress = $this->tenant()->runForCompany($this->atlas,
            fn () => app(OperationProgressReport::class)->for($this->operation->fresh()));

        $this->assertSame('18500000.000', $progress->reference?->toStorage(),
            'Two bills of lading are a sum, never a choice between them.');
    }

    #[Test]
    public function trips_recorded_before_anyone_named_a_ship_are_shown_not_dropped(): void
    {
        // Only legacy data can look like this — every path into the app stamps the vessel — so the
        // row is written directly here, which is exactly the state the chain must still add up in.
        $this->truck($this->aurora, '31 AL 114', '30');
        $orphan = $this->truck($this->ege, '31 AL 205', '28');
        $this->tenant()->runForCompany($this->atlas, fn () => $orphan->forceFill(['operation_vessel_id' => null])->save());

        $chain = $this->chain();
        $summary = $this->tenant()->runForCompany($this->atlas, fn () => app(TripSummary::class)->for($this->operation->fresh()));

        $this->assertTrue($chain->hasUnassigned());
        $this->assertSame($summary['port_net']->toStorage(), $chain->portNet()->toStorage());
        $this->assertSame('28000.000', array_values(array_filter($chain->links, fn (CargoChainLink $l) => $l->isUnassigned()))[0]->portNet->toStorage());
    }

    #[Test]
    public function a_vessel_cannot_be_taken_off_the_operation_once_something_is_measured_on_her(): void
    {
        $this->truck($this->aurora, '31 AL 114', '30');

        $this->tenant()->runForCompany($this->atlas, function (): void {
            try {
                app(DetachVesselFromOperation::class)($this->owner, $this->aurora->fresh());
                $this->fail('A vessel with trips was removed.');
            } catch (InvalidOperation $e) {
                $this->assertSame('operations.errors.vessel_has_trips', $e->translationKey);
            }

            // The Ege has no trips, only her bill of lading — which is evidence too.
            try {
                app(DetachVesselFromOperation::class)($this->owner, $this->ege->fresh());
                $this->fail('A vessel with a recorded figure was removed.');
            } catch (InvalidOperation $e) {
                $this->assertSame('operations.errors.vessel_has_figures', $e->translationKey);
            }
        });

        $this->assertSame(2, $this->tenant()->runForCompany($this->atlas,
            fn () => $this->operation->operationVessels()->count()), 'Both ships are still on the operation.');
    }

    #[Test]
    public function the_lead_vessel_follows_the_parcels(): void
    {
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $operation = $this->operationFor(OperationStatus::Nominated);
            $attach = app(AttachVesselToOperation::class);
            $first = $attach($this->owner, $operation, $this->vessel('MV Levant Star', '9321483'));
            $second = $attach($this->owner, $operation, $this->vessel('MV Bosphorus Pride', null));

            $this->assertSame($first->vessel_id, $operation->fresh()?->vessel_id, 'The first parcel is the lead.');

            app(DetachVesselFromOperation::class)($this->owner, $first->fresh());

            $this->assertSame($second->vessel_id, $operation->fresh()?->vessel_id, 'The next one takes over.');
        });
    }

    #[Test]
    public function the_capture_screen_asks_for_the_vessel_and_the_operation_shows_each_chain(): void
    {
        $this->truck($this->aurora, '31 AL 114', '30.2', '29.8');

        $this->actingAs($this->owner)->get("/operations/{$this->operation->ulid}")->assertOk()
            ->assertSee('data-chain-row="'.$this->aurora->ulid.'"', false)
            ->assertSee('data-chain-row="'.$this->ege->ulid.'"', false)
            ->assertSee('data-chain-ship-truck', false)
            ->assertSee(__('operations.vessels.title'));

        $this->actingAs($this->owner)->get("/operations/{$this->operation->ulid}/trips/capture")->assertOk()
            ->assertSee('id="load-vessel"', false)
            ->assertSee('MV Ege Trader');

        // Posting the form without a vessel comes back with the reason, not a trip.
        $this->actingAs($this->owner)->post("/operations/{$this->operation->ulid}/trips", [
            'vehicle' => '31 AL 300', 'net' => '30', 'unit' => 't', 'measured_at' => '2026-09-16T08:00',
        ])->assertSessionHasErrors('vessel');

        $this->actingAs($this->owner)->post("/operations/{$this->operation->ulid}/trips", [
            'vessel' => $this->ege->ulid, 'vehicle' => '31 AL 300', 'net' => '30', 'unit' => 't', 'measured_at' => '2026-09-16T08:00',
        ])->assertSessionHasNoErrors();

        $this->assertSame($this->ege->id, $this->tenant()->runForCompany($this->atlas,
            fn () => TransportLeg::query()->where('vehicle_identifier', '31AL300')->sole()->operation_vessel_id));
    }

    #[Test]
    public function the_offline_capture_api_carries_the_vessel_too(): void
    {
        $bootstrap = $this->actingAs($this->owner)->getJson("/capture-api/operations/{$this->operation->ulid}/bootstrap")->assertOk();
        $this->assertSame([$this->aurora->ulid, $this->ege->ulid], array_column($bootstrap->json('vessels'), 'id'));

        $payload = ['vehicle' => '31 AL 400', 'net' => '29', 'unit' => 't', 'measured_at' => '2026-09-16T09:00', 'client_uuid' => (string) Str::uuid()];

        $this->actingAs($this->owner)->postJson("/capture-api/operations/{$this->operation->ulid}/loads", $payload)
            ->assertStatus(422)->assertJsonPath('code', 'trips.errors.vessel_required');

        $this->actingAs($this->owner)->postJson("/capture-api/operations/{$this->operation->ulid}/loads",
            [...$payload, 'vessel' => $this->aurora->ulid])->assertCreated();

        $this->assertSame($this->aurora->id, $this->tenant()->runForCompany($this->atlas,
            fn () => TransportLeg::query()->where('vehicle_identifier', '31AL400')->sole()->operation_vessel_id));
    }
}
