<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Invoicing\Enums\InvoiceDirection;
use App\Domain\Invoicing\Enums\InvoiceStage;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Invoice;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class InvoiceTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $finance;

    private Operation $operation;

    private Contract $sales;

    private Contract $purchase;

    private Counterparty $carrier;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create(['reporting_currency' => 'USD']);
        $this->finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);

        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        $this->operation = $this->tenant()->runForCompany($this->atlas, function () use ($coal, $taranto, $iskenderun): Operation {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-INV', 'status' => OperationStatus::Completed, 'status_changed_at' => now()])->save();

            $party = function (string $name, CounterpartyType $type): Counterparty {
                $c = Counterparty::factory()->create(['name' => $name]);
                (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $c->id, 'type' => $type])->save();

                return $c;
            };
            $buyer = $party('Iskenderun Steel Works', CounterpartyType::Buyer);
            $supplier = $party('Mediterranean Coal Trading', CounterpartyType::Supplier);
            $this->carrier = $party('Anadolu Lojistik', CounterpartyType::Carrier);

            $save = app(SaveContract::class);
            $link = app(LinkContractToOperation::class);
            $this->sales = $save(new ContractData(type: ContractType::Sales, reference: 'ATL-ISC-1', status: ContractStatus::Active, counterparty: $buyer, commodity: $coal,
                priceBasis: PriceBasis::Fixed, unitPrice: '132.5000', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne));
            $this->purchase = $save(new ContractData(type: ContractType::Purchase, reference: 'MCT-1', status: ContractStatus::Active, counterparty: $supplier, commodity: $coal,
                priceBasis: PriceBasis::Formula, priceFormula: 'API2 average + 2.50 USD/t'));
            $link->link($this->finance, $this->sales, $operation);
            $link->link($this->finance, $this->purchase, $operation);

            $figure = app(RecordVesselFigure::class);
            $figure($this->finance, $operation, new VesselFigureData(VesselFigureKind::BillOfLading, '18500', UnitOfMeasure::MetricTonne, CarbonImmutable::parse('2026-09-01 10:00', 'UTC'), DataConfidence::Confirmed));
            $figure($this->finance, $operation, new VesselFigureData(VesselFigureKind::DischargeDraftSurvey, '18410.2', UnitOfMeasure::MetricTonne, CarbonImmutable::parse('2026-09-12 10:00', 'UTC'), DataConfidence::Surveyor));

            return $operation;
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function generate(Contract $contract, string $stage, ?User $actor = null): TestResponse
    {
        return $this->actingAs($actor ?? $this->finance)->from('/invoices')
            ->post("/operations/{$this->operation->ulid}/invoices/generate", ['contract' => $contract->ulid, 'stage' => $stage]);
    }

    private function latest(): Invoice
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => Invoice::query()->with('lines')->latest('id')->firstOrFail());
    }

    private function transition(Invoice $invoice, string $status, ?string $reason = null, ?User $actor = null): TestResponse
    {
        return $this->actingAs($actor ?? $this->finance)->from("/invoices/{$invoice->ulid}")
            ->post("/invoices/{$invoice->ulid}/transition", array_filter(['status' => $status, 'reason' => $reason]));
    }

    #[Test]
    public function a_provisional_sales_invoice_bills_the_bl_quantity_and_the_final_one_the_outturn(): void
    {
        $this->generate($this->sales, 'provisional')->assertSessionHasNoErrors()->assertRedirect();
        $provisional = $this->latest();

        $this->assertSame(['INV-2026-0001', InvoiceDirection::Receivable, InvoiceStage::Provisional, InvoiceStatus::Draft, 'USD'],
            [$provisional->number, $provisional->direction, $provisional->stage, $provisional->status, $provisional->currency]);
        // 18,500 t × 132.50 USD
        $this->assertSame('2451250.0000', $provisional->total);
        $line = $provisional->lines->sole();
        $this->assertSame(['18500000.000', 't', '132.500000', 'bl_figure'], [$line->quantity_base, $line->unit, $line->unit_price, $line->basis]);

        // Generating again returns the same draft instead of a second invoice.
        $this->generate($this->sales, 'provisional')->assertSessionHasNoErrors();
        $this->assertSame(1, $this->tenant()->runForCompany($this->atlas, fn () => Invoice::query()->count()));

        $this->transition($provisional, 'issued')->assertSessionHasNoErrors();
        $this->assertSame(InvoiceStatus::Issued, $provisional->fresh()?->status);
        $this->actingAs($this->finance)->post("/invoices/{$provisional->ulid}/lines", ['category' => 'other', 'description' => 'Late addition', 'amount' => '10'])
            ->assertSessionHasErrors(['status' => __('invoices.errors.not_editable')]);

        // Final invoice on the discharge draft survey: 18,410.2 t × 132.50
        $this->generate($this->sales, 'final')->assertSessionHasNoErrors();
        $final = $this->latest();
        $this->assertSame(['INV-2026-0002', InvoiceStage::Final, '2439351.5000'], [$final->number, $final->stage, $final->total]);
        $this->assertSame('discharge_draft_survey', $final->lines->sole()->basis);

        $this->transition($final, 'issued')->assertSessionHasNoErrors();
        $this->transition($final, 'paid')->assertSessionHasNoErrors();
        $this->assertCount(3, $this->auditEntries(AuditEvent::InvoiceStatusChanged));
        $this->actingAs($this->finance)->get("/invoices/{$final->ulid}")->assertOk()->assertSee('$2,439,351.50', false)->assertSee(__('invoices.bases.discharge_draft_survey'));
    }

    #[Test]
    public function a_formula_priced_contract_is_invoiced_by_adding_the_settled_amount(): void
    {
        $this->generate($this->purchase, 'final')->assertSessionHasNoErrors()->assertSessionHas('status', __('invoices.flash.generated_without_price'));
        $invoice = $this->latest();
        $this->assertCount(0, $invoice->lines);
        $this->assertSame('0.0000', $invoice->total);

        $this->transition($invoice, 'issued')->assertSessionHasErrors(['status' => __('invoices.errors.needs_lines')]);

        $this->actingAs($this->finance)->from("/invoices/{$invoice->ulid}")->post("/invoices/{$invoice->ulid}/lines", [
            'category' => 'other', 'description' => 'API2 September average settlement', 'amount' => '2402500', 'quantity' => '18410.2', 'quantity_unit' => 't', 'unit_price' => '130.5',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->finance)->post("/invoices/{$invoice->ulid}/lines", ['category' => 'other', 'description' => 'Quality penalty', 'amount' => '-12000'])->assertSessionHasNoErrors();
        $this->actingAs($this->finance)->post("/invoices/{$invoice->ulid}/lines", ['category' => 'other', 'description' => 'Zero line', 'amount' => '0'])->assertSessionHasErrors('amount');

        $invoice = $invoice->fresh(['lines']);
        $this->assertSame('2390500.0000', $invoice?->total, 'Lines add up, penalties included.');

        $line = $invoice?->lines->last();
        $this->actingAs($this->finance)->from("/invoices/{$invoice?->ulid}")->delete("/invoice-lines/{$line?->ulid}")->assertSessionHasNoErrors();
        $this->assertSame('2402500.0000', $invoice?->fresh()?->total);
    }

    #[Test]
    public function received_invoices_are_approved_or_rejected_by_someone_with_that_authority(): void
    {
        $this->actingAs($this->finance)->from('/invoices')->post("/operations/{$this->operation->ulid}/invoices", [
            'direction' => 'payable', 'stage' => 'final', 'counterparty' => $this->carrier->ulid, 'number' => 'AL-2026-771',
            'issue_date' => '2026-09-16', 'currency' => 'USD', 'tax_amount' => '1500',
        ])->assertSessionHasNoErrors();
        $invoice = $this->latest();
        $this->assertSame(['AL-2026-771', InvoiceDirection::Payable, InvoiceStatus::Draft], [$invoice->number, $invoice->direction, $invoice->status]);

        $this->actingAs($this->finance)->post("/invoices/{$invoice->ulid}/lines", ['category' => 'inland_transport', 'description' => '93 trips Iskenderun → steel works', 'amount' => '11625'])->assertSessionHasNoErrors();
        $this->assertSame(['11625.0000', '13125.0000'], [$invoice->fresh()?->subtotal, $invoice->fresh()?->total], 'Tax is added to the line total.');

        $this->transition($invoice, 'received')->assertSessionHasNoErrors();

        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->transition($invoice, 'approved', null, $operations)->assertForbidden();
        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $this->actingAs($executive)->get("/invoices/{$invoice->ulid}")->assertOk()->assertDontSee('data-target="approved"', false);

        $this->transition($invoice, 'rejected')->assertSessionHasErrors(['reason' => __('invoices.errors.reason_required')]);
        $this->transition($invoice, 'rejected', 'Tariff is 12.50/t, invoice uses 13.00/t')->assertSessionHasNoErrors();
        $this->assertSame(InvoiceStatus::Rejected, $invoice->fresh()?->status);
        $this->transition($invoice, 'received')->assertSessionHasNoErrors();
        $this->transition($invoice, 'approved')->assertSessionHasNoErrors();
        $this->transition($invoice, 'paid')->assertSessionHasNoErrors();
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()?->status);

        $this->actingAs($this->finance)->get('/invoices?direction=payable')->assertOk()->assertSee('data-invoice="AL-2026-771"', false);
    }

    #[Test]
    public function invoices_follow_permissions_and_tenants(): void
    {
        $this->generate($this->sales, 'provisional')->assertSessionHasNoErrors();
        $invoice = $this->latest();

        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->actingAs($operations)->get('/invoices')->assertForbidden();
        $this->generate($this->sales, 'final', $operations)->assertForbidden();

        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $this->actingAs($executive)->get('/invoices')->assertOk()->assertSee('data-invoice="INV-2026-0001"', false);
        $this->actingAs($executive)->post("/invoices/{$invoice->ulid}/lines", ['category' => 'other', 'description' => 'Not allowed', 'amount' => '1'])->assertForbidden();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get('/invoices')->assertOk()->assertSee('data-empty', false);
        $this->actingAs($intruder)->get("/invoices/{$invoice->ulid}")->assertNotFound();
        $this->actingAs($intruder)->post("/invoices/{$invoice->ulid}/transition", ['status' => 'cancelled', 'reason' => 'Intrusion attempt'])->assertNotFound();
        $this->assertSame(InvoiceStatus::Draft, $invoice->fresh()?->status);
    }
}
