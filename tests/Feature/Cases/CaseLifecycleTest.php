<?php

declare(strict_types=1);

namespace Tests\Feature\Cases;

use App\Domain\Anomaly\Enums\AnomalyRule;
use App\Domain\Anomaly\Enums\AnomalyStatus;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Cargo\Actions\SaveToleranceProfile;
use App\Domain\Cargo\DTOs\ToleranceProfileData;
use App\Domain\Cargo\Enums\ToleranceScope;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Logistics\Actions\RecordTruckArrival;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\Actions\SaveTransportAsset;
use App\Domain\Logistics\DTOs\TruckArrivalData;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\Enums\AssetKind;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Operation\Enums\OperationStatus;
use App\Models\Anomaly;
use App\Models\CaseEvidence;
use App\Models\CaseFile;
use App\Models\CaseNote;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Document;
use App\Models\Operation;
use App\Models\Port;
use App\Models\ReconciliationRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class CaseLifecycleTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $manager;

    private Operation $operation;

    private Counterparty $carrier;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->manager = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->operation = $this->operationWithShortTrip($this->atlas);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function operationWithShortTrip(Company $company): Operation
    {
        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        return $this->tenant()->runForCompany($company, function () use ($company, $coal, $taranto, $iskenderun): Operation {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-'.uniqid(), 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();
            $party = function (string $name, CounterpartyType $type): Counterparty {
                $c = Counterparty::factory()->create(['name' => $name]);
                (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $c->id, 'type' => $type])->save();

                return $c;
            };
            $carrier = Counterparty::query()->where('name', 'Anadolu Lojistik')->first();
            if ($carrier === null) {
                // Company-wide setup, once per company.
                app(SaveToleranceProfile::class)(new ToleranceProfileData(ToleranceScope::Leg, '0', '0.5', $coal, minimumTolerance: Quantity::of('200', UnitOfMeasure::Kilogram)));
                $carrier = $party('Anadolu Lojistik', CounterpartyType::Carrier);
                app(SaveTransportAsset::class)(AssetKind::Truck, '31 AL 2', $carrier, Quantity::of('34', UnitOfMeasure::MetricTonne), null, null);
            }
            if ($company->is($this->atlas)) {
                $this->carrier = $carrier;
            }
            $contract = app(SaveContract::class)(new ContractData(type: ContractType::Purchase, reference: 'PC-'.uniqid(), status: ContractStatus::Active, counterparty: $party('Supplier '.uniqid(), CounterpartyType::Supplier),
                commodity: $coal, priceBasis: PriceBasis::Fixed, unitPrice: '118.50', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne));
            app(LinkContractToOperation::class)->link($this->manager, $contract, $operation);

            $leg = app(RecordTruckLoad::class)($this->manager, $operation, new TruckLoadData('31 AL 2', WeighbridgeReading::from(null, null, '31000', UnitOfMeasure::Kilogram), CarbonImmutable::parse('2026-09-15 06:00', 'UTC'), ticketNumber: 'P-2'));
            app(RecordTruckArrival::class)($this->manager, $leg, new TruckArrivalData(WeighbridgeReading::from(null, null, '29450', UnitOfMeasure::Kilogram), CarbonImmutable::parse('2026-09-15 07:30', 'UTC')));

            return $operation;
        });
    }

    private function shortage(): Anomaly
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => Anomaly::query()->where('operation_id', $this->operation->id)->where('rule', AnomalyRule::LegShortage)->sole());
    }

    private function case(): CaseFile
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => CaseFile::query()->sole());
    }

    private function openFromAnomaly(): TestResponse
    {
        $anomaly = $this->shortage();
        $draft = $this->actingAs($this->manager)->get('/cases/create?anomaly='.$anomaly->ulid)->assertOk();
        preg_match_all('/name="evidence\[\]" value="([^"]+)"/', (string) $draft->getContent(), $matches);

        return $this->actingAs($this->manager)->post('/cases', [
            'operation' => $this->operation->ulid, 'type' => 'carrier_loss', 'title' => 'Short delivery 31 AL 2 #1',
            'counterparty' => $this->carrier->ulid, 'currency' => 'USD', 'amount_detected' => '183.675', 'quantity' => '1.55', 'quantity_unit' => 't',
            'time_bar_on' => '2026-12-14', 'evidence' => $matches[1],
        ]);
    }

    private function transition(string $status, ?string $reason = null): TestResponse
    {
        $case = $this->case();

        return $this->actingAs($this->manager)->from("/cases/{$case->ulid}")->post("/cases/{$case->ulid}/transition", array_filter(['status' => $status, 'reason' => $reason]));
    }

    #[Test]
    public function a_case_is_drafted_from_an_exception_with_calculated_value_and_evidence(): void
    {
        $anomaly = $this->shortage();
        $this->actingAs($this->manager)->get('/cases/create?anomaly='.$anomaly->ulid)->assertOk()
            ->assertSee('value="carrier_loss" selected', false)
            // 1,550 kg × 118.50 USD/t
            ->assertSee('value="183.6750"', false)
            ->assertSee('value="USD"', false)
            ->assertSee('<option value="'.$this->carrier->ulid.'" selected>', false)
            ->assertSee('anomaly:'.$anomaly->ulid, false)
            ->assertSee('transport_leg:', false)
            ->assertSee('measurement_event:', false);

        $this->openFromAnomaly()->assertSessionHasNoErrors()->assertRedirect();
        $case = $this->case();
        $this->assertSame('CASE-2026-0001', $case->reference);
        $this->assertSame([CaseType::CarrierLoss, CaseStatus::Open], [$case->type, $case->status]);
        $this->assertSame(['183.6750', '1550.000', '2026-12-14'], [$case->amount_detected, $case->quantity_base, $case->time_bar_on?->format('Y-m-d')]);
        $this->assertSame(4, $this->tenant()->runForCompany($this->atlas, fn () => CaseEvidence::query()->count()));
        $this->assertSame(AnomalyStatus::Acknowledged, $anomaly->fresh()?->status);
        $this->assertCount(1, $this->auditEntries(AuditEvent::AnomalyTriaged));

        $this->actingAs($this->manager)->get("/cases/{$case->ulid}")->assertOk()->assertSee('CASE-2026-0001')->assertSee('31 AL 2 #1');
        $this->actingAs($this->manager)->get("/operations/{$this->operation->ulid}/anomalies?status=acknowledged")->assertOk()->assertSee(__('cases.linked_case', ['reference' => 'CASE-2026-0001']));
    }

    #[Test]
    public function the_claim_workflow_is_guarded_and_recoveries_add_up(): void
    {
        $this->openFromAnomaly()->assertSessionHasNoErrors();
        $case = $this->case();

        $this->actingAs($this->manager)->post("/cases/{$case->ulid}/recoveries", ['amount' => '10', 'received_on' => '2026-09-15'])->assertSessionHasErrors(['status' => __('cases.errors.recovery_status')]);
        $this->transition('submitted')->assertSessionHasErrors(['status' => __('cases.errors.submit_requirements')]);
        $this->transition('negotiating')->assertSessionHasErrors(['status' => __('cases.errors.transition')]);

        $this->actingAs($this->manager)->put("/cases/{$case->ulid}", [
            'type' => 'carrier_loss', 'title' => 'Short delivery 31 AL 2 #1', 'counterparty' => $this->carrier->ulid, 'currency' => 'USD',
            'amount_detected' => '183.675', 'amount_claimed' => '183.68', 'owner' => $this->manager->ulid,
        ])->assertSessionHasNoErrors();
        $this->transition('submitted')->assertSessionHasNoErrors();
        $this->assertNotNull($this->case()->submitted_at);
        $this->assertSame($this->manager->id, $this->case()->owner_user_id);

        $this->transition('recovered')->assertSessionHasErrors(['status' => __('cases.errors.recovered_requires_money')]);
        $this->actingAs($this->manager)->post("/cases/{$case->ulid}/notes", ['kind' => 'correspondence', 'body' => 'Claim letter sent', 'occurred_on' => '2026-09-15'])->assertSessionHasErrors('direction');
        $this->actingAs($this->manager)->post("/cases/{$case->ulid}/notes", ['kind' => 'correspondence', 'direction' => 'in', 'body' => 'Carrier accepts 150 USD now, rest after review', 'occurred_on' => '2026-09-15', 'external_reference' => 'AL/2026/88'])->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->post("/cases/{$case->ulid}/recoveries", ['amount' => '150', 'received_on' => '2026-09-16'])->assertSessionHasErrors('received_on');
        $this->actingAs($this->manager)->post("/cases/{$case->ulid}/recoveries", ['amount' => '150', 'received_on' => '2026-09-15', 'reference' => 'CN-4471'])->assertSessionHasNoErrors();
        $this->assertSame('150.0000', $this->case()->amount_recovered);

        $this->transition('recovered')->assertSessionHasNoErrors();
        $this->assertNotNull($this->case()->closed_at);
        $this->actingAs($this->manager)->put("/cases/{$case->ulid}", ['type' => 'carrier_loss', 'title' => 'Changed after closing', 'currency' => 'USD'])->assertSessionHasErrors(['status' => __('cases.errors.closed')]);

        $this->transition('negotiating')->assertSessionHasErrors(['reason' => __('cases.errors.reason_required')]);
        $this->transition('negotiating', 'Remaining 33.68 USD agreed after review')->assertSessionHasNoErrors();
        $this->assertNull($this->case()->closed_at);
        $this->actingAs($this->manager)->post("/cases/{$case->ulid}/recoveries", ['amount' => '33.68', 'received_on' => '2026-09-15'])->assertSessionHasNoErrors();
        $this->transition('recovered')->assertSessionHasNoErrors();

        $case = $this->case();
        $this->assertSame(['183.6800', CaseStatus::Recovered], [$case->amount_recovered, $case->status]);
        $this->assertCount(4, $this->auditEntries(AuditEvent::CaseStatusChanged));
        $this->assertCount(2, $this->auditEntries(AuditEvent::CaseRecoveryRecorded));

        $this->actingAs($this->manager)->get("/cases/{$case->ulid}")->assertOk()
            ->assertSee('data-case-status="recovered"', false)->assertSee('AL/2026/88')->assertSee('CN-4471')
            ->assertSee(__('cases.status_line', ['from' => CaseStatus::Negotiating->label(), 'to' => CaseStatus::Recovered->label()]));
        $this->actingAs($this->manager)->get('/cases')->assertOk()
            ->assertSee('$183.68', false)->assertSee(__('cases.kpi.rate', ['rate' => '100.0']));

        // Correspondence attachments live on the case.
        $this->actingAs($this->manager)->from("/cases/{$case->ulid}")->post('/documents', [
            'documentable_type' => 'case_file', 'documentable' => $case->ulid, 'document_type' => 'correspondence',
            'file' => UploadedFile::fake()->createWithContent('claim-letter.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"),
        ])->assertSessionHasNoErrors();
        $this->assertSame('case_file', $this->tenant()->runForCompany($this->atlas, fn () => Document::query()->sole()->documentable_type));
    }

    #[Test]
    public function a_write_off_needs_a_reason_and_a_run_can_seed_a_supplier_claim(): void
    {
        $this->openFromAnomaly()->assertSessionHasNoErrors();
        $this->transition('written_off')->assertSessionHasErrors('reason');
        $this->transition('written_off', 'Below insurance deductible')->assertSessionHasNoErrors();
        $this->assertSame(CaseStatus::WrittenOff, $this->case()->status);

        $this->actingAs($this->manager)->post("/operations/{$this->operation->ulid}/reconciliation")->assertSessionHas('status');
        $run = $this->tenant()->runForCompany($this->atlas, fn () => ReconciliationRun::query()->sole());
        $this->actingAs($this->manager)->get('/cases/create?run='.$run->ulid)->assertOk()
            ->assertSee('value="supplier_short_load" selected', false)
            ->assertSee('value="'.$run->exposure_amount.'"', false)
            ->assertSee('reconciliation_run:'.$run->ulid, false);
    }

    #[Test]
    public function timeline_days_follow_the_company_time_zone(): void
    {
        $this->tenant()->runAsSystem(fn () => $this->atlas->forceFill(['default_timezone' => 'Europe/Istanbul'])->save());
        $this->openFromAnomaly()->assertSessionHasNoErrors();
        $case = $this->case();
        $this->actingAs($this->manager)->put("/cases/{$case->ulid}", ['type' => 'carrier_loss', 'title' => 'Short delivery', 'counterparty' => $this->carrier->ulid, 'currency' => 'USD', 'amount_claimed' => '100'])->assertSessionHasNoErrors();

        // 22:30 UTC is already 01:30 on the 16th in Istanbul.
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 22:30:00', 'UTC'));
        $this->transition('submitted')->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->post("/cases/{$case->ulid}/recoveries", ['amount' => '40', 'received_on' => '2026-09-16'])->assertSessionHasNoErrors();
        $this->actingAs($this->manager)->post("/cases/{$case->ulid}/recoveries", ['amount' => '40', 'received_on' => '2026-09-17'])->assertSessionHasErrors('received_on');

        $days = $this->tenant()->runForCompany($this->atlas, fn () => CaseNote::query()->where('case_file_id', $case->id)->orderBy('id')->get()->map(fn ($n) => $n->kind->value.'@'.$n->occurred_on->format('Y-m-d'))->all());
        $this->assertSame(['status_change@2026-09-16', 'recovery@2026-09-16'], $days);
    }

    #[Test]
    public function permissions_and_tenant_boundaries_apply_to_cases(): void
    {
        $this->openFromAnomaly()->assertSessionHasNoErrors();
        $case = $this->case();

        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $this->actingAs($executive)->get('/cases')->assertOk();
        $this->actingAs($executive)->get("/cases/{$case->ulid}")->assertOk()->assertDontSee('data-target=', false);
        $this->actingAs($executive)->post("/cases/{$case->ulid}/transition", ['status' => 'evidence_gathering'])->assertForbidden();
        $this->actingAs($executive)->get('/cases/create?operation='.$this->operation->ulid)->assertForbidden();

        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get('/cases')->assertForbidden();

        // Evidence from another operation is refused; a rival's evidence reference does not resolve.
        $other = $this->operationWithShortTrip($this->atlas);
        $otherAnomaly = $this->tenant()->runForCompany($this->atlas, fn () => Anomaly::query()->where('operation_id', $other->id)->where('rule', AnomalyRule::LegShortage)->sole());
        $this->actingAs($this->manager)->from("/cases/{$case->ulid}")->post("/cases/{$case->ulid}/evidence", ['anomaly' => $otherAnomaly->ulid])
            ->assertSessionHasErrors(['evidence' => __('cases.errors.evidence_not_in_operation')]);

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get("/cases/{$case->ulid}")->assertNotFound();
        $this->actingAs($intruder)->post("/cases/{$case->ulid}/transition", ['status' => 'written_off', 'reason' => 'Not our business'])->assertNotFound();
        $this->actingAs($intruder)->get('/cases')->assertOk()->assertDontSee('CASE-2026-0001');
        $this->actingAs($intruder)->post('/cases', ['operation' => $this->operation->ulid, 'type' => 'other', 'title' => 'Intrusion', 'currency' => 'USD'])->assertNotFound();

        $rivalOperation = $this->operationWithShortTrip($rival);
        $this->actingAs($intruder)->post('/cases', [
            'operation' => $rivalOperation->ulid, 'type' => 'other', 'title' => 'Own case', 'currency' => 'EUR', 'evidence' => ['anomaly:'.$this->shortage()->ulid],
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, $this->tenant()->runForCompany($rival, fn () => CaseEvidence::query()->count()));
        $this->assertSame(CaseStatus::Open, $case->fresh()?->status);
    }
}
