<?php

declare(strict_types=1);

namespace Tests\Feature\Laytime;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Sof\Actions\RecordSofEvent;
use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Enums\PortSide;
use App\Models\CaseFile;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\LaytimeCalculation;
use App\Models\Operation;
use App\Models\Port;
use App\Models\SofEventType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Database\Seeders\ReferenceSofEventTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DemurrageClaimTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $commercial;

    private Operation $operation;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class, ReferenceSofEventTypesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->commercial = $this->memberWithRole($this->atlas, SystemRole::CommercialManager);

        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);
        $this->operation = $this->tenant()->runForCompany($this->atlas, function () use ($coal, $taranto, $iskenderun): Operation {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-DEM', 'status' => OperationStatus::Completed, 'status_changed_at' => now(),
                'bl_quantity_base' => '10000000.000', 'bl_quantity_original' => '10000', 'bl_quantity_unit' => 't'])->save();
            $type = fn (string $code) => SofEventType::query()->whereNull('company_id')->where('code', $code)->sole();
            foreach ([['nor_tendered', '2026-09-07 05:00', null], ['commenced_cargo', '2026-09-07 12:00', null], ['weather_stoppage', '2026-09-07 20:00', '2026-09-07 23:00'], ['completed_cargo', '2026-09-09 17:00', null]] as [$code, $at, $end]) {
                app(RecordSofEvent::class)($this->commercial, $operation, new SofEventData($type($code), PortSide::Discharge, CarbonImmutable::parse($at, 'UTC'), $end ? CarbonImmutable::parse($end, 'UTC') : null, DataConfidence::Confirmed));
            }

            return $operation;
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function terms(ContractType $type, CounterpartyType $party, string $name): void
    {
        $this->tenant()->runForCompany($this->atlas, function () use ($type, $party, $name): void {
            $counterparty = Counterparty::factory()->create(['name' => $name]);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $counterparty->id, 'type' => $party])->save();
            $contract = app(SaveContract::class)(new ContractData(type: $type, reference: 'T-'.$type->value, status: ContractStatus::Active, counterparty: $counterparty,
                dischargeRate: '5000', dischargeRateUnit: UnitOfMeasure::MetricTonne, laytimeBasis: LaytimeBasis::Shinc, noticeTimeHours: 6,
                demurrageRatePerDay: '12000', despatchRatePerDay: '6000', demurrageCurrency: 'USD', claimTimeBarDays: 90));
            app(LinkContractToOperation::class)->link($this->commercial, $contract, $this->operation);
        });
    }

    private function savedCalculation(): LaytimeCalculation
    {
        $this->actingAs($this->commercial)->post("/operations/{$this->operation->ulid}/laytime")->assertSessionHasNoErrors();

        return $this->tenant()->runForCompany($this->atlas, fn () => LaytimeCalculation::query()->latest('id')->firstOrFail());
    }

    private function openClaim(LaytimeCalculation $calculation): CaseFile
    {
        $draft = $this->actingAs($this->commercial)->get('/cases/create?laytime='.$calculation->ulid)->assertOk();
        preg_match_all('/name="evidence\[\]" value="([^"]+)"/', (string) $draft->getContent(), $evidence);
        preg_match('/name="direction".*?<option value="(\w+)" selected>/s', (string) $draft->getContent(), $direction);
        preg_match('/name="counterparty".*?<option value="(\w+)" selected>/s', (string) $draft->getContent(), $counterparty);
        preg_match('/name="time_bar_on"[^>]*value="([\d-]+)"/s', (string) $draft->getContent(), $timeBar);
        preg_match('/name="amount_claimed"[^>]*value="([\d.]*)"/s', (string) $draft->getContent(), $claimed);

        $this->actingAs($this->commercial)->post('/cases', [
            'operation' => $this->operation->ulid, 'laytime_calculation' => $calculation->ulid, 'type' => 'demurrage', 'direction' => $direction[1] ?? 'receivable',
            'title' => 'Demurrage OP-DEM', 'counterparty' => $counterparty[1] ?? null, 'currency' => 'USD', 'amount_detected' => '1500',
            'amount_claimed' => $claimed[1] ?? null, 'time_bar_on' => $timeBar[1] ?? null, 'evidence' => $evidence[1],
        ])->assertSessionHasNoErrors();

        return $this->tenant()->runForCompany($this->atlas, fn () => CaseFile::query()->latest('id')->firstOrFail());
    }

    private function transition(CaseFile $case, string $status, ?string $reason = null): TestResponse
    {
        return $this->actingAs($this->commercial)->from("/cases/{$case->ulid}")->post("/cases/{$case->ulid}/transition", array_filter(['status' => $status, 'reason' => $reason]));
    }

    #[Test]
    public function owners_demurrage_under_a_charter_party_is_a_payable_claim_with_derived_time_bar(): void
    {
        $this->terms(ContractType::VoyageCharter, CounterpartyType::Shipowner, 'Aurora Maritime');
        $calculation = $this->savedCalculation();
        $this->actingAs($this->commercial)->get("/operations/{$this->operation->ulid}/laytime")->assertSee('data-open-claim', false);

        $this->actingAs($this->commercial)->get('/cases/create?laytime='.$calculation->ulid)->assertOk()
            ->assertSee('value="demurrage" selected', false)
            ->assertSee('value="payable" selected', false)
            ->assertSee('value="1500.0000"', false)
            // completed 20:00 local on 9 Sep + 90 days
            ->assertSee('value="2026-12-08"', false)
            ->assertSee('laytime_calculation:'.$calculation->ulid, false);

        $case = $this->openClaim($calculation);
        $this->assertSame([CaseType::Demurrage, ClaimDirection::Payable, $calculation->id, $calculation->contract_id], [$case->type, $case->direction, $case->laytime_calculation_id, $case->contract_id]);
        $this->assertNull($case->amount_claimed, 'Owners have not claimed yet.');
        $this->assertSame('2026-12-08', $case->time_bar_on?->format('Y-m-d'));

        $this->actingAs($this->commercial)->get("/cases/{$case->ulid}")->assertOk()
            ->assertSee('data-case-direction="payable"', false)
            ->assertSee('data-checklist-item="laytime_calculation" data-present="1"', false)
            ->assertSee('data-checklist-item="charter_party" data-present="0"', false)
            ->assertDontSee('data-checklist-item="invoice"', false);

        // Owners' claim received: 1,500 claimed; payable claims need no document gate.
        $this->actingAs($this->commercial)->put("/cases/{$case->ulid}", ['type' => 'demurrage', 'direction' => 'payable', 'title' => 'Demurrage OP-DEM', 'currency' => 'USD', 'amount_detected' => '1500', 'amount_claimed' => '1500', 'counterparty' => $case->counterparty?->ulid, 'time_bar_on' => '2026-12-08'])->assertSessionHasNoErrors();
        $this->transition($case, 'submitted')->assertSessionHasNoErrors();

        $this->actingAs($this->commercial)->from("/cases/{$case->ulid}")->post("/cases/{$case->ulid}/agreements", ['amount' => '1350', 'agreed_on' => '2026-09-16'])->assertSessionHasErrors('agreed_on');
        $this->actingAs($this->commercial)->post("/cases/{$case->ulid}/agreements", ['amount' => '1350', 'agreed_on' => '2026-09-15', 'note' => '10 % discount for early payment'])->assertSessionHasNoErrors();
        $this->actingAs($this->commercial)->post("/cases/{$case->ulid}/recoveries", ['amount' => '1350', 'received_on' => '2026-09-15', 'reference' => 'SWIFT-0915'])->assertSessionHasNoErrors();
        $this->transition($case, 'recovered')->assertSessionHasNoErrors();

        $case = $case->fresh();
        $this->assertSame(['1500.0000', '1350.0000', '1350.0000', CaseStatus::Recovered], [$case?->amount_claimed, $case?->amount_agreed, $case?->amount_recovered, $case?->status]);
        $this->assertCount(1, $this->auditEntries(AuditEvent::CaseAgreementRecorded));
        $this->actingAs($this->commercial)->get("/cases/{$case?->ulid}")->assertOk()
            ->assertSee(__('cases.payment_line', ['amount' => '$1,350.00']))->assertSee(__('cases.agreement_line', ['amount' => '$1,350.00']));
        $this->actingAs($this->commercial)->get('/cases')->assertOk()->assertSee('data-kpi-direction="payable"', false)->assertSee(__('cases.kpi.paid'));
    }

    #[Test]
    public function demurrage_receivable_under_a_sales_contract_is_submitted_with_its_documents(): void
    {
        $this->terms(ContractType::Sales, CounterpartyType::Buyer, 'Iskenderun Steel Works');
        $case = $this->openClaim($this->savedCalculation());
        $this->assertSame([ClaimDirection::Receivable, '1500.0000'], [$case->direction, $case->amount_claimed]);

        $this->transition($case, 'submitted')->assertSessionHasErrors(['reason' => __('cases.errors.documents_missing')]);

        foreach (['statement_of_facts' => [$this->operation->ulid, 'operation'], 'notice_of_readiness' => [$this->operation->ulid, 'operation'], 'invoice' => [$case->ulid, 'case_file']] as $type => [$parent, $parentType]) {
            $this->actingAs($this->commercial)->from("/cases/{$case->ulid}")->post('/documents', [
                'documentable_type' => $parentType, 'documentable' => $parent, 'document_type' => $type,
                'file' => UploadedFile::fake()->createWithContent($type.'.pdf', "%PDF-1.4\n% {$type}\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"),
            ])->assertSessionHasNoErrors();
        }

        $this->actingAs($this->commercial)->get("/cases/{$case->ulid}")->assertOk()->assertDontSee('data-present="0"', false);
        $this->transition($case, 'submitted')->assertSessionHasNoErrors();
        $this->assertSame(CaseStatus::Submitted, $case->fresh()?->status);
    }

    #[Test]
    public function missing_documents_can_be_skipped_only_with_a_recorded_reason_and_despatch_reverses_direction(): void
    {
        $this->terms(ContractType::Sales, CounterpartyType::Buyer, 'Iskenderun Steel Works');
        $case = $this->openClaim($this->savedCalculation());
        $this->transition($case, 'submitted', 'Buyer accepts electronic SOF copy by email')->assertSessionHasNoErrors();
        $this->actingAs($this->commercial)->get("/cases/{$case->ulid}")->assertOk()->assertSee('Buyer accepts electronic SOF copy by email');

        // Discharge completed early (override): laytime saved → despatch, which the seller pays the buyer.
        $this->actingAs($this->commercial)->post("/operations/{$this->operation->ulid}/laytime/overrides", ['field' => 'completed_at', 'at' => '2026-09-09T01:00', 'reason' => 'Signed SOF shows completion at 01:00'])->assertSessionHasNoErrors();
        $calculation = $this->savedCalculation();
        $this->assertSame(0, $calculation->demurrage_minutes);
        $this->actingAs($this->commercial)->get('/cases/create?laytime='.$calculation->ulid)->assertOk()
            ->assertSee('value="payable" selected', false)->assertSee(__('cases.draft.despatch_title', ['operation' => 'OP-DEM', 'contract' => 'T-sales']));
    }
}
