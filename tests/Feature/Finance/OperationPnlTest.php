<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Finance\Actions\SyncDerivedCosts;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\CostSource;
use App\Domain\Finance\Enums\CostStatus;
use App\Domain\Finance\Services\OperationPnl;
use App\Domain\Finance\ValueObjects\OperationPnlResult;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Money\Actions\SaveExchangeRate;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStage;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Cost;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Invoice;
use App\Models\LaytimeCalculation;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The result of an operation: 1,000 t bought at 120 and sold at 132.50 USD/t, 416,400 TRY of port charges booked
 * at 41.64 and worth 34.70 on the report date, a 500 USD despatch credit and an 800 EUR line with no rate at all.
 */
final class OperationPnlTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $finance;

    private Operation $operation;

    private Contract $sales;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 09:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create(['reporting_currency' => 'USD', 'default_timezone' => 'Europe/Istanbul']);
        $this->finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);

        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        $this->operation = $this->tenant()->runForCompany($this->atlas, function () use ($coal, $taranto, $iskenderun): Operation {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-PNL', 'status' => OperationStatus::Completed, 'status_changed_at' => now(), 'bl_date' => '2026-09-05'])->save();

            $party = function (string $name, CounterpartyType $type): Counterparty {
                $party = Counterparty::factory()->create(['name' => $name]);
                (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $party->id, 'type' => $type])->save();

                return $party;
            };

            $save = app(SaveContract::class);
            $link = app(LinkContractToOperation::class);
            $purchase = $save(new ContractData(type: ContractType::Purchase, reference: 'PUR-PNL', status: ContractStatus::Active,
                counterparty: $party('Mediterranean Coal Trading', CounterpartyType::Supplier), commodity: $coal,
                priceBasis: PriceBasis::Fixed, unitPrice: '120.0000', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne));
            $this->sales = $save(new ContractData(type: ContractType::Sales, reference: 'SAL-PNL', status: ContractStatus::Active,
                counterparty: $party('Iskenderun Steel Works', CounterpartyType::Buyer), commodity: $coal,
                priceBasis: PriceBasis::Fixed, unitPrice: '132.5000', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne));
            $link->link($this->finance, $purchase, $operation);
            $link->link($this->finance, $this->sales, $operation);

            app(RecordVesselFigure::class)($this->finance, $operation, new VesselFigureData(
                VesselFigureKind::BillOfLading, '1000', UnitOfMeasure::MetricTonne, CarbonImmutable::parse('2026-09-05 10:00', 'UTC'), DataConfidence::Confirmed));

            $rates = app(SaveExchangeRate::class);
            $rates($this->finance, 'USD', 'TRY', '41.6400', CarbonImmutable::parse('2026-09-10', 'UTC'), 'TCMB');
            $rates($this->finance, 'USD', 'TRY', '34.7000', CarbonImmutable::parse('2026-09-17', 'UTC'), 'TCMB');

            return $operation;
        });

        // Costs entered by hand, each in the currency it was invoiced in.
        foreach ([
            ['port_charges', 'confirmed', 'Port dues Iskenderun', '416400', 'TRY', '2026-09-10'],
            ['despatch', 'confirmed', 'Despatch earned at load port', '500', 'USD', '2026-09-08'],
            ['agency', 'confirmed', 'Agency fee Taranto', '800', 'EUR', '2026-09-04'],
        ] as [$category, $status, $description, $amount, $currency, $on]) {
            $this->actingAs($this->finance)->from("/operations/{$this->operation->ulid}/costs")->post("/operations/{$this->operation->ulid}/costs", [
                'category' => $category, 'status' => $status, 'description' => $description, 'amount' => $amount, 'currency' => $currency, 'incurred_on' => $on,
            ])->assertSessionHasNoErrors();
        }

        // The sales invoice we issued, and the cargo cost the purchase contract implies.
        $this->actingAs($this->finance)->from('/invoices')->post("/operations/{$this->operation->ulid}/invoices/generate", [
            'contract' => $this->sales->ulid, 'stage' => 'provisional',
        ])->assertSessionHasNoErrors();
        $invoice = $this->tenant()->runForCompany($this->atlas, fn () => Invoice::query()->latest('id')->sole());
        $this->actingAs($this->finance)->from("/invoices/{$invoice->ulid}")->post("/invoices/{$invoice->ulid}/transition", ['status' => 'issued'])->assertSessionHasNoErrors();
        $this->tenant()->runForCompany($this->atlas, fn () => app(SyncDerivedCosts::class)($this->finance, $this->operation));
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function the_purchase_contract_becomes_the_cargo_cost_of_the_operation(): void
    {
        $cargo = $this->tenant()->runForCompany($this->atlas, fn () => Cost::query()->where('category', CostCategory::Cargo)->sole());

        // 1,000 t at 120.00 USD/t, estimated because only the bill of lading figure exists so far.
        $this->assertSame(['120000.0000', 'USD', CostSource::Contract, CostStatus::Estimated, '1000000.000'], [
            $cargo->amount, $cargo->currency, $cargo->source, $cargo->status, $cargo->quantity_base,
        ]);
        $this->assertStringContainsString('PUR-PNL', $cargo->description);
    }

    #[Test]
    public function the_result_is_built_on_the_rate_of_each_date_and_the_rate_movement_is_its_own_line(): void
    {
        $pnl = $this->pnl();

        // Revenue 132,500; costs 120,000 cargo + 10,000 port dues (416,400 / 41.64); credit 500 despatch → 3,000.
        $this->assertSame(['132500.0000', '130000.0000', '500.0000', '3000.0000'], [
            $pnl->revenue->toStorage(), $pnl->cost->toStorage(), $pnl->credit->toStorage(), $pnl->result->toStorage(),
        ]);
        $this->assertSame('2.26', $pnl->marginPct?->toString(), '3,000 of 132,500 revenue.');

        // At 34.70 those port dues are worth 12,000 USD: 2,000 more cost, so the currency costs us 2,000.
        $this->assertSame(['-2000.0000', '1000.0000'], [$pnl->fxEffect->toStorage(), $pnl->resultAtClosing->toStorage()]);
        $this->assertTrue($pnl->hasFxEffect());

        // The euro line has no rate at all: listed, never counted as zero.
        $this->assertCount(1, $pnl->unconverted);
        $this->assertSame('800.0000', $pnl->unconverted[0]->original->toStorage());
        $this->assertSame(['EUR' => '-800.0000', 'TRY' => '-416400.0000', 'USD' => '13000.0000'], $pnl->exposure);

        $port = collect($pnl->section('cost'))->firstWhere(fn ($line) => $line->original->currency === 'TRY');
        $this->assertSame(['10000.0000', '12000.0000', '2000.0000'], [
            $port?->historical?->converted->toStorage(), $port?->closing?->converted->toStorage(), $port?->fxEffect()?->toStorage(),
        ]);
        // The stored quote is USD/TRY, so the line carries its inverse — the rate it was actually valued with.
        $this->assertSame(['TRY', 'USD', '0.0240153698', 'TCMB'], [
            $port?->historical?->rate?->base, $port?->historical?->rate?->quote,
            $port?->historical?->rate?->rate->toString(), $port?->historical?->rate?->source,
        ]);
    }

    #[Test]
    public function the_report_date_can_be_moved_and_the_page_shows_what_changed(): void
    {
        $this->actingAs($this->finance)->get("/operations/{$this->operation->ulid}/pnl")->assertOk()
            ->assertSee('$132,500.00', false)
            ->assertSee('$3,000.00', false)
            ->assertSee('$1,000.00', false)
            ->assertSee('-$2,000.00', false)
            ->assertSee('$500.00', false)
            ->assertSee(__('finance.pnl.unconverted', ['count' => 1]))
            ->assertSee('data-exposure="TRY"', false)
            ->assertSee('1 TRY = 0.0240153698 USD (TCMB)')
            ->assertSee(__('finance.pnl.revenue_line', ['number' => 'INV-2026-0001', 'counterparty' => 'Iskenderun Steel Works']))
            ->assertDontSee('finance.pnl.', false);

        // On the day the cost was booked, nothing has moved yet.
        $this->actingAs($this->finance)->get("/operations/{$this->operation->ulid}/pnl?as_of=2026-09-10")->assertOk()
            ->assertSee(__('finance.pnl.no_fx'))
            ->assertSee('data-no-fx', false);
        $this->assertSame('0.0000', $this->pnl(CarbonImmutable::parse('2026-09-10', 'UTC'))->fxEffect->toStorage());

        $this->actingAs($this->finance)->get("/operations/{$this->operation->ulid}/pnl?as_of=not-a-date")->assertSessionHasErrors('as_of');

        // The result is reachable from the operation and from its costs.
        $this->actingAs($this->finance)->get("/operations/{$this->operation->ulid}/costs")->assertOk()->assertSee('data-open-pnl', false);
    }

    #[Test]
    public function the_result_follows_permissions_and_tenants(): void
    {
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get("/operations/{$this->operation->ulid}/pnl")->assertForbidden();

        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $this->actingAs($executive)->get("/operations/{$this->operation->ulid}/pnl")->assertOk()->assertSee('data-pnl-result', false);

        $rival = Company::factory()->create(['reporting_currency' => 'USD']);
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get("/operations/{$this->operation->ulid}/pnl")->assertNotFound();
    }

    /**
     * Laytime under a sales contract runs the other way: the buyer owes us the demurrage and we owe the buyer the
     * despatch, so the derived lines must be a credit and a cost respectively — never the charter party's direction.
     */
    #[Test]
    public function laytime_under_the_sales_contract_is_demurrage_receivable_and_despatch_payable(): void
    {
        $this->tenant()->runForCompany($this->atlas, function (): void {
            foreach ([['discharge', 900, 0, '1200.0000', null], ['load', 0, 600, null, '300.0000']] as [$side, $demurrage, $despatch, $demurrageAmount, $despatchAmount]) {
                (new LaytimeCalculation)->forceFill([
                    'operation_id' => $this->operation->id, 'port_side' => $side, 'contract_id' => $this->sales->id,
                    'engine_version' => 'test', 'stage' => ReconciliationStage::Final, 'input_hash' => str_repeat('a', 64), 'fingerprint' => str_repeat($side[0], 64),
                    'laytime_commenced_at' => '2026-09-08 06:00:00', 'ended_at' => '2026-09-10 06:00:00',
                    'allowed_minutes' => 2880, 'used_minutes' => 2880 + $demurrage - $despatch, 'remaining_minutes' => 0,
                    'demurrage_minutes' => $demurrage, 'despatch_minutes' => $despatch,
                    'demurrage_amount' => $demurrageAmount, 'despatch_amount' => $despatchAmount, 'currency' => 'USD',
                    'confidence' => DataConfidence::Calculated, 'inputs' => [], 'result' => [],
                ])->save();
            }
            app(SyncDerivedCosts::class)($this->finance, $this->operation);
        });

        $laytime = $this->tenant()->runForCompany($this->atlas, fn () => Cost::query()->where('source', CostSource::Laytime)->orderBy('category')->get());
        $this->assertSame([['demurrage_receivable', '1200.0000', true], ['despatch_payable', '300.0000', false]], $laytime
            ->map(fn (Cost $cost) => [$cost->category->value, $cost->amount, $cost->category->isCredit()])->values()->all());

        // 3,000 before; +1,200 demurrage the buyer owes us, −300 despatch we owe the buyer → 3,900.
        $pnl = $this->pnl();
        $this->assertSame(['130300.0000', '1700.0000', '3900.0000'], [$pnl->cost->toStorage(), $pnl->credit->toStorage(), $pnl->result->toStorage()]);
    }

    private function pnl(?CarbonImmutable $asOf = null): OperationPnlResult
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => app(OperationPnl::class)->for(
            $this->operation, 'USD', $asOf ?? CarbonImmutable::parse('2026-09-17', 'UTC'),
        ));
    }
}
