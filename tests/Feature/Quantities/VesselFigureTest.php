<?php

declare(strict_types=1);

namespace Tests\Feature\Quantities;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Document\Enums\DocumentType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Domain\Sof\Enums\PortSide;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Document;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class VesselFigureTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $operations;

    private Operation $operation;

    private Counterparty $surveyor;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->operation = $this->operationFor($this->atlas, 'Steam coal');
        $this->surveyor = $this->counterparty($this->atlas, 'Levant Survey', CounterpartyType::Surveyor);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function operationFor(Company $company, string $commodity, OperationStatus $status = OperationStatus::Discharging): Operation
    {
        [$cargo, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', $commodity)->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        return $this->tenant()->runForCompany($company, function () use ($cargo, $taranto, $iskenderun, $status): Operation {
            $operation = new Operation(['commodity_id' => $cargo->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-'.uniqid(), 'status' => $status, 'status_changed_at' => now()])->save();

            return $operation;
        });
    }

    private function counterparty(Company $company, string $name, CounterpartyType $type): Counterparty
    {
        return $this->tenant()->runForCompany($company, function () use ($name, $type): Counterparty {
            $counterparty = Counterparty::factory()->create(['name' => $name]);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $counterparty->id, 'type' => $type])->save();

            return $counterparty;
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function record(array $overrides = [], ?User $actor = null, ?Operation $operation = null): TestResponse
    {
        $operation ??= $this->operation;

        return $this->actingAs($actor ?? $this->operations)->from("/operations/{$operation->ulid}/quantities")->post("/operations/{$operation->ulid}/quantities", array_merge([
            'kind' => 'discharge_draft_survey', 'quantity' => '18412.350', 'unit' => 't', 'measured_at' => '2026-09-15T09:30',
            'confidence' => 'surveyor', 'moisture_pct' => '8.75', 'surveyor' => $this->surveyor->ulid, 'reference' => 'LSS-DS-4471',
        ], $overrides));
    }

    /**
     * @return Collection<int, MeasurementEvent>
     */
    private function figures(): Collection
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => MeasurementEvent::query()->whereNull('transport_leg_id')->orderBy('id')->get());
    }

    #[Test]
    public function a_discharge_draft_survey_is_recorded_as_a_measurement_event(): void
    {
        $this->record()->assertSessionHasNoErrors()->assertRedirect("/operations/{$this->operation->ulid}/quantities");

        $figure = $this->figures()->sole();
        $this->assertSame(MeasurementPoint::DraftSurvey, $figure->point);
        $this->assertSame(PortSide::Discharge, $figure->port_side);
        $this->assertSame(DataConfidence::Surveyor, $figure->confidence);
        $this->assertSame('18412350.000', $figure->quantity_base);
        $this->assertSame('8.7500', $figure->moisture_pct);
        $this->assertSame($this->surveyor->id, $figure->surveyor_id);
        $this->assertSame('LSS-DS-4471', $figure->ticket_number);
        // 09:30 in Iskenderun (UTC+3).
        $this->assertSame('2026-09-15 06:30:00', $figure->measured_at->format('Y-m-d H:i:s'));

        $this->actingAs($this->operations)->get("/operations/{$this->operation->ulid}/quantities")->assertOk()
            ->assertSee('18,412.350 t')
            // 18,412.35 t × 0.9125 = 16,801.269375 t → shown to three decimals
            ->assertSee('16,801.269 t')
            ->assertSee('Levant Survey');
    }

    #[Test]
    public function the_bill_of_lading_is_dated_in_load_port_time(): void
    {
        $this->record(['kind' => 'bill_of_lading', 'confidence' => 'confirmed', 'surveyor' => null, 'moisture_pct' => null, 'measured_at' => '2026-09-01T18:00'])->assertSessionHasNoErrors();

        $figure = $this->figures()->sole();
        $this->assertSame(MeasurementPoint::Origin, $figure->point);
        $this->assertSame(PortSide::Load, $figure->port_side);
        // 18:00 in Taranto (UTC+2 in September).
        $this->assertSame('2026-09-01 16:00:00', $figure->measured_at->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function figures_are_validated_against_the_cargo_and_references(): void
    {
        $this->record(['unit' => 'm3'])->assertSessionHasErrors('unit');
        $this->record(['quantity' => '0'])->assertSessionHasErrors('quantity');
        $this->record(['measured_at' => '2026-09-15T18:00'])->assertSessionHasErrors(['measured_at' => __('trips.errors.future')]);
        $this->record(['moisture_pct' => '100'])->assertSessionHasErrors('moisture_pct');
        $this->record(['confidence' => 'calculated'])->assertSessionHasErrors('confidence');

        $carrier = $this->counterparty($this->atlas, 'Anadolu Lojistik', CounterpartyType::Carrier);
        $this->record(['surveyor' => $carrier->ulid])->assertSessionHasErrors(['surveyor' => __('quantities.errors.not_a_surveyor')]);

        $rival = Company::factory()->create();
        $foreignSurveyor = $this->counterparty($rival, 'Other Survey', CounterpartyType::Surveyor);
        $this->record(['surveyor' => $foreignSurveyor->ulid])->assertSessionHasErrors('surveyor');

        $otherOperation = $this->operationFor($this->atlas, 'Steam coal');
        $document = $this->tenant()->runForCompany($this->atlas, function () use ($otherOperation): Document {
            $document = new Document;
            $document->forceFill([
                'documentable_type' => 'operation', 'documentable_id' => $otherOperation->id, 'document_type' => DocumentType::DraftSurveyReport,
                'title' => 'Other survey', 'original_filename' => 'survey.pdf', 'storage_path' => 'x/survey.bin', 'mime_type' => 'application/pdf', 'size_bytes' => 10, 'sha256' => str_repeat('a', 64),
            ])->save();

            return $document;
        });
        $this->record(['source_document' => $document->ulid])->assertSessionHasErrors(['source_document' => __('quantities.errors.document_not_in_operation')]);

        // Moisture only for moisture-governed cargo.
        $wheat = $this->operationFor($this->atlas, 'Wheat');
        $this->record(['moisture_pct' => '12'], operation: $wheat)->assertSessionHasErrors(['moisture_pct' => __('quantities.errors.moisture_not_governed')]);
        $this->record(['moisture_pct' => null], operation: $wheat)->assertSessionHasNoErrors();

        $this->assertCount(1, $this->figures());
    }

    #[Test]
    public function a_correction_supersedes_the_figure_with_a_reason_and_keeps_both(): void
    {
        $this->record()->assertSessionHasNoErrors();
        $original = $this->figures()->sole();

        $correct = fn (array $data) => $this->actingAs($this->operations)->from("/operations/{$this->operation->ulid}/quantities")
            ->post("/vessel-figures/{$original->ulid}/correct", array_merge([
                'kind' => 'discharge_draft_survey', 'quantity' => '18402.350', 'unit' => 't', 'measured_at' => '2026-09-15T09:30',
                'confidence' => 'surveyor', 'moisture_pct' => '8.75', 'surveyor' => $this->surveyor->ulid,
            ], $data));

        $correct(['reason' => ''])->assertSessionHasErrors('reason');
        $correct(['kind' => 'bill_of_lading', 'reason' => 'Wrong figure type'])->assertSessionHasErrors('measurement');
        $correct(['reason' => 'Typo in constant: revised report rev. 2'])->assertSessionHasNoErrors();

        [$old, $new] = $this->figures()->all();
        $this->assertSame($new->id, $old->superseded_by_id);
        $this->assertSame('Typo in constant: revised report rev. 2', $old->supersede_reason);
        $this->assertNull($new->superseded_at);
        $this->assertSame('18402350.000', $new->quantity_base);
        $this->assertCount(1, $this->auditEntries(AuditEvent::MeasurementSuperseded));

        $correct(['reason' => 'Second attempt on the old figure'])->assertSessionHasErrors('measurement');
    }

    #[Test]
    public function permissions_and_tenant_boundaries_apply(): void
    {
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get("/operations/{$this->operation->ulid}/quantities")->assertOk()->assertDontSee(__('quantities.submit'));
        $this->record([], $field)->assertForbidden();

        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $this->record([], $executive)->assertForbidden();

        $this->record()->assertSessionHasNoErrors();
        $figure = $this->figures()->sole();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get("/operations/{$this->operation->ulid}/quantities")->assertNotFound();
        $this->record([], $intruder)->assertNotFound();
        $this->actingAs($intruder)->post("/vessel-figures/{$figure->ulid}/correct", ['reason' => 'Trying to change it'])->assertNotFound();

        $closed = $this->operationFor($this->atlas, 'Steam coal', OperationStatus::Closed);
        $this->record([], operation: $closed)->assertForbidden();
    }
}
