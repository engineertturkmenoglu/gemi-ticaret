<?php

declare(strict_types=1);

namespace Tests\Feature\Anomalies;

use App\Domain\Anomaly\Actions\SyncAnomalies;
use App\Domain\Anomaly\Enums\AnomalyRule;
use App\Domain\Anomaly\Enums\AnomalySeverity;
use App\Domain\Anomaly\Enums\AnomalyStatus;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Cargo\Actions\SaveToleranceProfile;
use App\Domain\Cargo\DTOs\ToleranceProfileData;
use App\Domain\Cargo\Enums\ToleranceScope;
use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Evidence\Actions\AttachTicketPhoto;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Logistics\Actions\RecordTruckArrival;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\Actions\SaveTransportAsset;
use App\Domain\Logistics\Actions\SupersedeMeasurement;
use App\Domain\Logistics\DTOs\TruckArrivalData;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\Enums\AssetKind;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Models\Anomaly;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Operation;
use App\Models\Port;
use App\Models\TransportLeg;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Database\Seeders\Support\ExifJpeg;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AnomalyDetectionTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $manager;

    private Operation $operation;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->manager = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->operation = $this->scenario();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /**
     * Five trips built to fire every trip rule once, a contract minimum above the BL, and a
     * provisional reconciliation outside tolerance.
     */
    private function scenario(): Operation
    {
        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        return $this->tenant()->runForCompany($this->atlas, function () use ($coal, $taranto, $iskenderun): Operation {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-ANOM', 'status' => OperationStatus::Discharging, 'status_changed_at' => now(),
                'bl_quantity_base' => '18500000.000', 'bl_quantity_original' => '18500', 'bl_quantity_unit' => 't'])->save();

            app(SaveToleranceProfile::class)(new ToleranceProfileData(ToleranceScope::Leg, '0', '0.5', $coal, minimumTolerance: Quantity::of('200', UnitOfMeasure::Kilogram)));

            $party = function (string $name, CounterpartyType $type): Counterparty {
                $counterparty = Counterparty::factory()->create(['name' => $name]);
                (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $counterparty->id, 'type' => $type])->save();

                return $counterparty;
            };
            $carrier = $party('Anadolu Lojistik', CounterpartyType::Carrier);
            foreach (['31 AL 1', '31 AL 2', '31 AL 3', '31 AL 5'] as $plate) {
                app(SaveTransportAsset::class)(AssetKind::Truck, $plate, $carrier, Quantity::of('32', UnitOfMeasure::MetricTonne), null, null);
            }
            $contract = app(SaveContract::class)(new ContractData(type: ContractType::Purchase, reference: 'PC-DF', status: ContractStatus::Active,
                counterparty: $party('Mediterranean Coal Trading', CounterpartyType::Supplier), commodity: $coal, quantity: '20000', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '5'));
            app(LinkContractToOperation::class)->link($this->manager, $contract, $operation);

            $load = app(RecordTruckLoad::class);
            $arrive = app(RecordTruckArrival::class);
            $at = CarbonImmutable::parse('2026-09-15 06:00', 'UTC');
            $trip = function (string $plate, string $port, ?string $destination, string $ticket, CarbonImmutable $departed) use ($load, $arrive, $operation): TransportLeg {
                $leg = $load($this->manager, $operation, new TruckLoadData($plate, WeighbridgeReading::from(null, null, $port, UnitOfMeasure::Kilogram), $departed, ticketNumber: $ticket));
                if ($destination !== null) {
                    $leg = $arrive($this->manager, $leg, new TruckArrivalData(WeighbridgeReading::from(null, null, $destination, UnitOfMeasure::Kilogram), $departed->addMinutes(90)));
                }

                return $leg;
            };

            $trip('31 AL 1', '33000', '32980', 'P-1', $at);           // over capacity (33,000 > 32,640)
            $trip('31 AL 2', '31000', '29450', 'P-2', $at);           // −5.00 % → critical shortage
            $trip('31 AL 3', '30000', '30400', 'P-3', $at);           // +1.33 % → high gain
            $trip('06 XX 9', '30500', null, 'P-4', $at->subHours(24)); // unregistered, 30 h in transit
            $trip('31 AL 5', '31000', '31000', 'P-1', $at);           // duplicate port ticket

            $bytes = ExifJpeg::make([], 'SHARED');
            foreach (['31AL1', '31AL5'] as $plate) {
                $measurement = TransportLeg::query()->where('vehicle_identifier', $plate)->sole()->measurements()->where('point', MeasurementPoint::WeighbridgePort)->sole();
                app(AttachTicketPhoto::class)($this->manager, $measurement, UploadedFile::fake()->createWithContent($plate.'.jpg', $bytes));
            }

            return $operation;
        });
    }

    /**
     * @return Collection<int, Anomaly>
     */
    private function anomalies(): Collection
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => Anomaly::query()->orderBy('id')->get());
    }

    private function one(AnomalyRule $rule): Anomaly
    {
        return $this->anomalies()->filter(fn (Anomaly $a) => $a->rule === $rule)->sole();
    }

    #[Test]
    public function every_rule_fires_with_its_severity_as_evidence_is_captured(): void
    {
        $bySeverity = $this->anomalies()->mapWithKeys(fn (Anomaly $a) => [$a->rule->value => $a->severity->value])->all();

        $this->assertEquals([
            'over_capacity' => 'medium',
            'leg_shortage' => 'critical',
            'leg_gain' => 'high',
            'unregistered_vehicle' => 'low',
            'overdue_in_transit' => 'medium',
            'duplicate_ticket' => 'high',
            'photo_evidence_review' => 'high',
            'deadfreight' => 'medium',
            'reconciliation_outside_tolerance' => 'medium',
        ], $bySeverity);
        $this->assertTrue($this->anomalies()->every(fn (Anomaly $a) => $a->status === AnomalyStatus::Open));

        $shortage = $this->one(AnomalyRule::LegShortage);
        $this->assertSame('-1550.000', $shortage->quantity_base);
        $this->assertSame('31 AL 2 (trip #2) delivered -1,550 kg (-5.00 %) against the port weight; allowed 200 kg.', $shortage->description());
        $this->assertSame('Contract PC-DF: loaded 18,500.000 t, minimum 19,000.000 t of 20,000.000 t (2.50 % short).', $this->one(AnomalyRule::Deadfreight)->description());
        $this->assertSame('06 XX 9 (trip #4) left 30.0 h ago; trips of this operation normally arrive within 24.0 h.', $this->one(AnomalyRule::OverdueInTransit)->description());

        app()->setLocale('tr');
        $this->assertSame('31 AL 2 (sefer #2) liman tartımına göre -1.550 kg (%-5,00) eksik teslim etti; izin verilen 200 kg.', $shortage->description());
        app()->setLocale('en');
    }

    #[Test]
    public function detection_is_idempotent_resolves_cleared_conditions_and_respects_dismissals(): void
    {
        $sync = app(SyncAnomalies::class);
        $before = $this->anomalies()->pluck('id')->all();
        $counts = $this->tenant()->runForCompany($this->atlas, fn () => $sync($this->operation));
        $this->assertSame(['created' => 0, 'reopened' => 0, 'resolved' => 0, 'active' => 9], $counts);
        $this->assertSame($before, $this->anomalies()->pluck('id')->all());

        // Dismiss the gain with a reason; it stays dismissed on re-detection.
        $gain = $this->one(AnomalyRule::LegGain);
        $this->actingAs($this->manager)->from('/anomalies')->post("/anomalies/{$gain->ulid}/triage", ['status' => 'dismissed'])->assertSessionHasErrors('reason');
        $this->actingAs($this->manager)->post("/anomalies/{$gain->ulid}/triage", ['status' => 'dismissed', 'reason' => 'Rain on the open trailer, confirmed by driver'])->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->post("/anomalies/{$gain->ulid}/triage", ['status' => 'resolved'])->assertSessionHasErrors('status');
        $this->tenant()->runForCompany($this->atlas, fn () => $sync($this->operation));
        $this->assertSame(AnomalyStatus::Dismissed, $this->one(AnomalyRule::LegGain)->status);
        $this->assertCount(1, $this->auditEntries(AuditEvent::AnomalyTriaged));

        // Correcting the destination weight clears the shortage automatically (observer-triggered detection).
        $shortage = $this->one(AnomalyRule::LegShortage);
        $destination = $this->tenant()->runForCompany($this->atlas, fn () => TransportLeg::query()->where('vehicle_identifier', '31AL2')->sole()->measurements()->where('point', MeasurementPoint::WeighbridgeDestination)->whereNull('superseded_at')->sole());
        $corrected = $this->tenant()->runForCompany($this->atlas, fn () => app(SupersedeMeasurement::class)($this->manager, $destination, WeighbridgeReading::from(null, null, '30990', UnitOfMeasure::Kilogram), DataConfidence::Confirmed, null, 'Ticket re-read: 30,990 kg'));
        $shortage = $shortage->fresh();
        $this->assertSame(AnomalyStatus::Resolved, $shortage?->status);
        $this->assertNotNull($shortage?->resolved_at);

        // The condition returns → the same anomaly reopens.
        $this->tenant()->runForCompany($this->atlas, fn () => app(SupersedeMeasurement::class)($this->manager, $corrected, WeighbridgeReading::from(null, null, '29450', UnitOfMeasure::Kilogram), DataConfidence::Confirmed, null, 'Original ticket confirmed'));
        $this->assertSame([AnomalyStatus::Open, $shortage?->id], [$this->one(AnomalyRule::LegShortage)->status, $this->one(AnomalyRule::LegShortage)->id]);
    }

    #[Test]
    public function exceptions_are_listed_triaged_by_permission_and_isolated_per_tenant(): void
    {
        $this->actingAs($this->manager)->get("/operations/{$this->operation->ulid}/anomalies")->assertOk()
            ->assertSee('data-anomaly="leg_shortage"', false)->assertSee(__('anomalies.rules.deadfreight.title'))->assertSee('data-detect', false);
        $this->actingAs($this->manager)->get('/anomalies?severity=critical')->assertOk()
            ->assertSee('data-anomaly="leg_shortage"', false)->assertDontSee('data-anomaly="leg_gain"', false)->assertSee('OP-ANOM');
        // The operation's own bar carries the count, so what is waiting is visible before clicking.
        $this->actingAs($this->manager)->get("/operations/{$this->operation->ulid}")->assertOk()
            ->assertSee('data-nav-section="exceptions"', false)
            ->assertSee('data-operation-stepper', false);

        $this->actingAs($this->manager)->post("/operations/{$this->operation->ulid}/anomalies/detect")
            ->assertSessionHas('status', __('anomalies.flash.detected', ['active' => 9, 'created' => 0, 'reopened' => 0, 'resolved' => 0]));

        $shortage = $this->one(AnomalyRule::LegShortage);
        $coordinator = $this->memberWithRole($this->atlas, SystemRole::LogisticsCoordinator);
        $this->actingAs($coordinator)->post("/anomalies/{$shortage->ulid}/triage", ['status' => 'acknowledged'])->assertSessionHasNoErrors();
        $this->assertSame(AnomalyStatus::Acknowledged, $shortage->fresh()?->status);

        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $this->actingAs($executive)->get('/anomalies')->assertOk()->assertDontSee('data-triage', false);
        $this->actingAs($executive)->post("/anomalies/{$shortage->ulid}/triage", ['status' => 'open'])->assertForbidden();
        $this->actingAs($executive)->post("/operations/{$this->operation->ulid}/anomalies/detect")->assertForbidden();

        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get('/anomalies')->assertForbidden();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get('/anomalies')->assertOk()->assertSee('data-empty', false)->assertDontSee('OP-ANOM');
        $this->actingAs($intruder)->get("/operations/{$this->operation->ulid}/anomalies")->assertNotFound();
        $this->actingAs($intruder)->post("/anomalies/{$shortage->ulid}/triage", ['status' => 'dismissed', 'reason' => 'Not ours to judge'])->assertNotFound();
        $this->assertSame(AnomalyStatus::Acknowledged, $shortage->fresh()?->status);
    }

    #[Test]
    public function the_scheduled_command_detects_time_based_exceptions(): void
    {
        $overdue = $this->one(AnomalyRule::OverdueInTransit);
        $this->assertSame(AnomalySeverity::Medium, $overdue->severity);

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-16 12:00:00', 'UTC'));
        $this->artisan('cargoflow:detect-anomalies')->assertSuccessful();

        // 54 h in transit is more than twice the 24 h norm.
        $this->assertSame(AnomalySeverity::High, $overdue->fresh()?->severity);
    }
}
