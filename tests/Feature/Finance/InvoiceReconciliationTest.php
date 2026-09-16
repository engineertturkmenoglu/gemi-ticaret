<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Anomaly\Enums\AnomalyRule;
use App\Domain\Anomaly\Enums\AnomalySeverity;
use App\Domain\Cases\Actions\OpenCase;
use App\Domain\Cases\Actions\RecordAgreement;
use App\Domain\Cases\Actions\TransitionCase;
use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Cases\Services\CaseDraftFactory;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Finance\Actions\SyncDerivedCosts;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\CostSource;
use App\Domain\Finance\Enums\CostStatus;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Services\InvoiceReconciliation;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Models\Anomaly;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Cost;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Invoice;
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

/**
 * A received invoice is checked against what our own records imply: the carrier's tariff for the trips
 * it carried, the saved laytime calculation for demurrage. Above tolerance it becomes an exception,
 * approval needs a reason, and once approved the invoice — not the tariff — is the cost we carry.
 */
final class InvoiceReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $finance;

    private Operation $operation;

    private Counterparty $carrier;

    private Counterparty $owner;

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
            $operation->forceFill(['reference' => 'OP-INVCHK', 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();

            $party = function (string $name, CounterpartyType $type): Counterparty {
                $party = Counterparty::factory()->create(['name' => $name]);
                (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $party->id, 'type' => $type])->save();

                return $party;
            };
            $this->carrier = $party('Anadolu Lojistik', CounterpartyType::Carrier);
            $this->owner = $party('Aurora Maritime', CounterpartyType::Shipowner);

            // 30 + 31 + 32 = 93 t carried by this carrier.
            $load = app(RecordTruckLoad::class);
            foreach ([['31 AL 1', '30'], ['31 AL 2', '31'], ['31 AL 3', '32']] as $i => [$plate, $tonnes]) {
                $load($this->finance, $operation, new TruckLoadData($plate, WeighbridgeReading::from(null, null, $tonnes, UnitOfMeasure::MetricTonne),
                    CarbonImmutable::parse('2026-09-16 06:00', 'UTC')->addHours($i), carrier: $this->carrier));
            }

            return $operation;
        });

        // 93 t at 12.00 USD/t = 1,116.00 USD expected inland transport.
        $this->actingAs($this->finance)->from('/logistics/carrier-rates')->post('/logistics/carrier-rates', [
            'carrier' => $this->carrier->ulid, 'mode' => 'truck', 'basis' => 'per_tonne', 'amount' => '12.00', 'currency' => 'USD', 'valid_from' => '2026-01-01',
        ])->assertSessionHasNoErrors();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, string>  $overrides
     */
    private function record(Counterparty $counterparty, string $number, array $overrides = []): Invoice
    {
        $this->actingAs($this->finance)->from('/invoices')->post("/operations/{$this->operation->ulid}/invoices", array_merge([
            'direction' => 'payable', 'stage' => 'final', 'counterparty' => $counterparty->ulid, 'number' => $number,
            'issue_date' => '2026-09-17', 'currency' => 'USD',
        ], $overrides))->assertSessionHasNoErrors();

        return $this->tenant()->runForCompany($this->atlas, fn () => Invoice::query()->where('number', $number)->sole());
    }

    private function line(Invoice $invoice, string $category, string $amount, string $description = 'Inland haulage'): void
    {
        $this->actingAs($this->finance)->from("/invoices/{$invoice->ulid}")
            ->post("/invoices/{$invoice->ulid}/lines", ['category' => $category, 'description' => $description, 'amount' => $amount])
            ->assertSessionHasNoErrors();
    }

    private function transition(Invoice $invoice, string $status, ?string $reason = null): TestResponse
    {
        return $this->actingAs($this->finance)->from("/invoices/{$invoice->ulid}")
            ->post("/invoices/{$invoice->ulid}/transition", array_filter(['status' => $status, 'reason' => $reason]));
    }

    private function check(Invoice $invoice): array
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => app(InvoiceReconciliation::class)->for($invoice->fresh()));
    }

    #[Test]
    public function an_invoice_above_the_carrier_tariff_is_flagged_needs_a_reason_to_approve_and_then_replaces_the_expected_cost(): void
    {
        // The expected inland cost stands on the tariff until an invoice arrives.
        $this->assertSame(['written' => 1, 'removed' => 0], $this->sync());
        $expectedCost = $this->costs()->sole();
        $this->assertSame([CostSource::CarrierRate, '1116.0000', CostStatus::Estimated], [$expectedCost->source, $expectedCost->amount, $expectedCost->status]);

        $invoice = $this->record($this->carrier, 'AL-2026-901');
        $this->line($invoice, 'inland_transport', '1200', '93 trips Iskenderun');
        $this->line($invoice, 'demurrage', '400', 'Waiting time at the berth');

        // 1,200 − 1,116 = 84 over on haulage (7.53 %); demurrage has no laytime calculation to compare with.
        $check = $this->check($invoice);
        $comparisons = collect($check['comparisons'])->keyBy(fn ($comparison) => $comparison->category->value);
        $this->assertTrue($check['overbilled']);
        $this->assertSame('1', $check['tolerance_pct']);
        $this->assertSame(['1116.0000', '84.0000', '7.53', 'carrier_tariff', false], [
            $comparisons['inland_transport']->expected?->toStorage(),
            $comparisons['inland_transport']->variance?->toStorage(),
            $comparisons['inland_transport']->variancePct?->toString(),
            $comparisons['inland_transport']->basis,
            $comparisons['inland_transport']->withinTolerance,
        ]);
        $this->assertTrue($comparisons['inland_transport']->isOverbilled());
        $this->assertSame([null, 'no_expectation', null], [
            $comparisons['demurrage']->expected,
            $comparisons['demurrage']->basis,
            $comparisons['demurrage']->withinTolerance,
        ]);

        $this->actingAs($this->finance)->get("/invoices/{$invoice->ulid}")->assertOk()
            ->assertSee('data-comparison="inland_transport"', false)
            ->assertSee('data-overbilled', false)
            ->assertSee(__('invoices.check.bases.carrier_tariff'))
            ->assertSee('$1,116.00', false)
            ->assertSee('7.53');

        $this->transition($invoice, 'received')->assertSessionHasNoErrors();

        // The exception is raised on the invoice, severity by how far over it is.
        $anomaly = $this->anomaly();
        $this->assertSame([AnomalyRule::InvoiceOverbilling, AnomalySeverity::High], [$anomaly?->rule, $anomaly?->severity]);
        $this->assertStringContainsString('AL-2026-901', $anomaly?->description() ?? '');

        // Approving it anyway is a decision that has to be written down.
        $this->transition($invoice, 'approved')->assertSessionHasErrors(['reason' => __('invoices.errors.overbilled_reason')]);
        $this->assertSame(InvoiceStatus::Received, $invoice->fresh()?->status);
        $this->transition($invoice, 'approved', 'Extra 84 USD accepted: two trips were re-weighed at the steel works.')->assertSessionHasNoErrors();
        $this->assertSame(InvoiceStatus::Approved, $invoice->fresh()?->status);

        // The approved invoice is now the cost; the tariff expectation for this carrier is gone.
        $this->sync();
        $costs = $this->costs()->keyBy(fn (Cost $cost) => $cost->category->value);
        $this->assertCount(2, $costs);
        $this->assertSame([CostSource::Invoice, '1200.0000', CostStatus::Confirmed, $this->carrier->id], [
            $costs['inland_transport']->source, $costs['inland_transport']->amount, $costs['inland_transport']->status, $costs['inland_transport']->counterparty_id,
        ]);
        $this->assertSame([CostSource::Invoice, '400.0000'], [$costs['demurrage']->source, $costs['demurrage']->amount]);
        $this->assertStringContainsString('AL-2026-901', (string) $costs['inland_transport']->description);

        // Paying it settles the lines rather than duplicating them.
        $this->transition($invoice, 'paid')->assertSessionHasNoErrors();
        $this->sync();
        $this->assertCount(2, $this->costs());
        $this->assertSame(CostStatus::Settled, $this->costs()->firstWhere('category', CostCategory::InlandTransport)?->status);
    }

    #[Test]
    public function an_invoice_that_matches_the_records_is_approved_without_a_reason_and_a_foreign_currency_is_not_compared(): void
    {
        // An agreed payable demurrage claim is what we expect the owners to invoice.
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $claim = app(OpenCase::class)($this->finance, $this->operation, new CaseData(
                type: CaseType::Demurrage, title: 'Owners demurrage', currency: 'USD', counterparty: $this->owner, amountClaimed: '1500', direction: ClaimDirection::Payable,
            ));
            app(TransitionCase::class)($this->finance, $claim, CaseStatus::Submitted);
            app(RecordAgreement::class)($this->finance, $claim, '1350', CarbonImmutable::parse('2026-09-17', 'UTC'));
        });

        $invoice = $this->record($this->owner, 'AUR-77');
        $this->line($invoice, 'demurrage', '1355', 'Demurrage as agreed');

        // 5 USD over on 1,350 is inside the 1 % band (13.50).
        $comparison = $this->check($invoice)['comparisons'][0];
        $this->assertSame(['1350.0000', 'agreed_claim', true, false], [$comparison->expected?->toStorage(), $comparison->basis, $comparison->withinTolerance, $comparison->isOverbilled()]);

        $this->transition($invoice, 'received')->assertSessionHasNoErrors();
        $this->transition($invoice, 'approved')->assertSessionHasNoErrors();
        $this->assertSame(InvoiceStatus::Approved, $invoice->fresh()?->status);
        $this->assertNull($this->anomaly(), 'Nothing to flag when the invoice matches the agreement.');

        // An invoice in another currency is shown, but never compared with a figure in ours.
        $euro = $this->record($this->carrier, 'AL-2026-902', ['currency' => 'EUR']);
        $this->line($euro, 'inland_transport', '1050', 'Haulage invoiced in euro');
        $euroCheck = $this->check($euro);
        $this->assertFalse($euroCheck['overbilled']);
        $this->assertSame([null, 'currency_mismatch'], [$euroCheck['comparisons'][0]->expected, $euroCheck['comparisons'][0]->basis]);
        $this->actingAs($this->finance)->get("/invoices/{$euro->ulid}")->assertOk()
            ->assertSee(__('invoices.check.bases.currency_mismatch'))
            ->assertDontSee('data-overbilled', false);

        // A sales invoice has nothing to reconcile against.
        $this->actingAs($this->finance)->from('/invoices')->post("/operations/{$this->operation->ulid}/invoices", [
            'direction' => 'receivable', 'stage' => 'final', 'counterparty' => $this->owner->ulid,
            'issue_date' => '2026-09-17', 'currency' => 'USD',
        ])->assertSessionHasNoErrors();
        $sales = $this->tenant()->runForCompany($this->atlas, fn () => Invoice::query()->where('direction', 'receivable')->sole());
        $this->assertSame([], $this->check($sales)['comparisons']);
    }

    #[Test]
    public function an_overbilling_case_is_drafted_from_the_invoice_with_the_variance_as_the_claim(): void
    {
        $invoice = $this->record($this->carrier, 'AL-2026-903');
        $this->line($invoice, 'inland_transport', '1300', '93 trips Iskenderun');
        $this->transition($invoice, 'received')->assertSessionHasNoErrors();

        $draft = $this->tenant()->runForCompany($this->atlas, fn () => app(CaseDraftFactory::class)->fromInvoice($invoice->fresh(), app(InvoiceReconciliation::class)));
        $this->assertSame([CaseType::InvoiceOverbilling, ClaimDirection::Receivable, '184.0000', '184.0000', 'USD'], [
            $draft->data->type, $draft->data->direction, $draft->data->amountDetected, $draft->data->amountClaimed, $draft->data->currency,
        ]);
        $this->assertSame($this->carrier->id, $draft->data->counterparty?->id);
        $this->assertStringContainsString('AL-2026-903', $draft->data->title);

        $this->actingAs($this->finance)->get("/cases/create?invoice={$invoice->ulid}")->assertOk()
            ->assertSee(__('cases.draft.help_invoice'))
            ->assertSee(__('cases.types.invoice_overbilling'))
            ->assertSee('184.00');

        // Opening it from the invoice keeps the invoice as evidence.
        $this->actingAs($this->finance)->from("/cases/create?invoice={$invoice->ulid}")->post('/cases', [
            'operation' => $this->operation->ulid, 'type' => 'invoice_overbilling', 'title' => 'Overbilling AL-2026-903', 'currency' => 'USD',
            'direction' => 'receivable', 'counterparty' => $this->carrier->ulid, 'amount_claimed' => '184', 'evidence' => ['invoice:'.$invoice->ulid],
        ])->assertSessionHasNoErrors();
    }

    private function sync(): array
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => app(SyncDerivedCosts::class)($this->finance, $this->operation));
    }

    private function costs(): Collection
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => Cost::query()->orderBy('id')->get());
    }

    private function anomaly(): ?Anomaly
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => Anomaly::query()->where('rule', AnomalyRule::InvoiceOverbilling)->whereNull('resolved_at')->first());
    }
}
