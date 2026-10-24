<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\CargoHandling;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\Incoterm;
use App\Domain\Contract\Enums\IncotermVariant;
use App\Domain\Finance\Services\CostResponsibility;
use App\Domain\Finance\ValueObjects\ResponsibilityLine;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Operation\Enums\OperationStatus;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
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
 * Who pays what is read off the contracts the way a desk reads them, and held against the costs recorded.
 */
final class CostResponsibilityTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $finance;

    private Commodity $coal;

    private Port $load;

    private Port $discharge;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-20 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create(['reporting_currency' => 'USD']);
        $this->finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);
        [$this->coal, $this->load, $this->discharge] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function fob_bought_cfr_sold_on_a_fios_charter_makes_freight_loading_trim_and_discharge_ours(): void
    {
        $operation = $this->operation('OP-FOB-CFR', [
            [ContractType::Purchase, Incoterm::FOB, null, null],
            [ContractType::Sales, Incoterm::CFR, null, null],
            [ContractType::VoyageCharter, null, null, CargoHandling::FreeInOutStowed],
        ]);

        $this->assertSame([
            'freight' => ['us', 'missing', 'charter'],
            'insurance' => ['counterparty', 'ok', 'buyer_insures'],
            'loading' => ['us', 'missing', 'we_trim'],
            'discharge' => ['us', 'missing', 'charter_free_out'],
            'inland' => ['counterparty', 'ok', 'buyer_trucks'],
            'customs' => ['counterparty', 'ok', 'buyer_clears'],
        ], $this->matrix($operation));

        // Once the freight and the stevedores are booked, every line agrees with the terms.
        $this->cost($operation, 'freight', '540000');
        $this->cost($operation, 'stevedoring', '36000');
        $this->assertSame(['ok', 'ok', 'ok'], [
            $this->matrix($operation)['freight'][1], $this->matrix($operation)['loading'][1], $this->matrix($operation)['discharge'][1],
        ]);

        // The costs page and the operation say so, to finance.
        $this->actingAs($this->finance)->get("/operations/{$operation->ulid}/costs")->assertOk()
            ->assertSee('data-cost-responsibility', false)->assertSee('data-responsibility="freight"', false);
    }

    #[Test]
    public function costs_booked_for_what_the_supplier_pays_are_flagged_as_possibly_double(): void
    {
        $operation = $this->operation('OP-CIF-CIF', [
            [ContractType::Purchase, Incoterm::CIF, null, null],
            [ContractType::Sales, Incoterm::CIF, null, null],
        ]);
        $this->cost($operation, 'freight', '400000');

        $matrix = $this->matrix($operation);
        $this->assertSame(['counterparty', 'unexpected', 'purchase_carriage'], $matrix['freight']);
        $this->assertSame(['counterparty', 'ok', 'purchase_insured'], $matrix['insurance'], 'the supplier\'s CIF cover runs through to our CIF buyer');

        $this->actingAs($this->finance)->get("/operations/{$operation->ulid}")->assertOk()->assertSee('data-cost-warnings="1"', false);
        $operations = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($operations)->get("/operations/{$operation->ulid}")->assertOk()->assertDontSee('data-cost-warnings', false);
    }

    #[Test]
    public function the_sale_term_decides_insurance_discharge_and_customs(): void
    {
        $cif = $this->matrix($this->operation('OP-CIF', [[ContractType::Purchase, Incoterm::FOB, null, null], [ContractType::Sales, Incoterm::CIF, null, null]]));
        $this->assertSame(['us', 'missing', 'we_carry'], $cif['freight'], 'FOB bought, CIF sold, no charter linked yet');
        $this->assertSame(['us', 'missing', 'sale_requires_insurance'], $cif['insurance']);
        $this->assertSame(['unknown', 'unknown', 'charter_terms_missing'], $cif['discharge']);

        $dap = $this->matrix($this->operation('OP-DAP', [[ContractType::Purchase, Incoterm::FOB, null, null], [ContractType::Sales, Incoterm::DAP, null, null]]));
        $this->assertSame(['us', 'advisable', 'risk_to_destination'], $dap['insurance']);
        $this->assertSame(['us', 'missing', 'we_deliver'], $dap['discharge']);
        $this->assertSame(['us', 'missing', 'we_truck'], $dap['inland']);
        $this->assertSame(['counterparty', 'ok', 'buyer_clears'], $dap['customs']);

        $ddp = $this->matrix($this->operation('OP-DDP', [[ContractType::Purchase, Incoterm::FOB, null, null], [ContractType::Sales, Incoterm::DDP, null, null]]));
        $this->assertSame(['us', 'missing', 'we_clear'], $ddp['customs']);

        $fo = $this->matrix($this->operation('OP-CFR-FO', [
            [ContractType::Purchase, Incoterm::FOB, IncotermVariant::StowedTrimmed, null],
            [ContractType::Sales, Incoterm::CFR, IncotermVariant::FreeOut, null],
            [ContractType::TimeCharter, null, null, CargoHandling::FreeInOutStowedTrimmed],
        ]));
        $this->assertSame(['counterparty', 'ok', 'buyer_discharges'], $fo['discharge'], 'CFR free out: the buyer discharges');
        $this->assertSame(['counterparty', 'ok', 'supplier_loads'], $fo['loading'], 'FOB stowed and trimmed: the supplier pays the trimming too');
        $this->assertSame(['us', 'missing', 'charter'], $fo['freight'], 'a time charter is ours to pay as hire');

        $bare = $this->matrix($this->operation('OP-BARE', [[ContractType::Purchase, null, null, null], [ContractType::Sales, null, null, null]]));
        $this->assertSame('unknown', $bare['freight'][0]);
        $this->assertSame('unknown', $bare['loading'][0]);
    }

    #[Test]
    public function before_the_ship_arrives_an_unbooked_cost_of_ours_is_pending_not_missing(): void
    {
        $operation = $this->operation('OP-NOMINATED', [
            [ContractType::Purchase, Incoterm::FOB, null, null],
            [ContractType::Sales, Incoterm::CFR, null, null],
            [ContractType::VoyageCharter, null, null, CargoHandling::Liner],
        ]);
        $this->tenant()->runForCompany($this->atlas, fn () => $operation->forceFill(['status' => OperationStatus::Nominated])->save());

        $matrix = $this->matrix($operation);
        $this->assertSame(['us', 'pending', 'charter'], $matrix['freight']);
        $this->assertSame(['counterparty', 'ok', 'owner_discharges'], $matrix['discharge'], 'liner terms: the owner discharges in the freight');
        $this->actingAs($this->finance)->get("/operations/{$operation->ulid}")->assertOk()->assertDontSee('data-cost-warnings', false);
    }

    /**
     * @param  list<array{0: ContractType, 1: ?Incoterm, 2: ?IncotermVariant, 3: ?CargoHandling}>  $contracts
     */
    private function operation(string $reference, array $contracts): Operation
    {
        return $this->tenant()->runForCompany($this->atlas, function () use ($reference, $contracts): Operation {
            $operation = new Operation(['commodity_id' => $this->coal->id, 'load_port_id' => $this->load->id, 'discharge_port_id' => $this->discharge->id]);
            $operation->forceFill(['reference' => $reference, 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();

            foreach ($contracts as $index => [$type, $incoterm, $variant, $handling]) {
                $party = Counterparty::factory()->create(['name' => $reference.' party '.$index]);
                (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $party->id, 'type' => $type->counterpartyTypes()[0]])->save();
                $contract = app(SaveContract::class)(new ContractData(type: $type, reference: $reference.'-'.$index, status: ContractStatus::Active,
                    counterparty: $party, commodity: $this->coal, incoterm: $incoterm, incotermVariant: $variant, cargoHandling: $handling));
                app(LinkContractToOperation::class)->link($this->finance, $contract, $operation);
            }

            return $operation;
        });
    }

    private function cost(Operation $operation, string $category, string $amount): void
    {
        $this->actingAs($this->finance)->from("/operations/{$operation->ulid}/costs")->post("/operations/{$operation->ulid}/costs", [
            'category' => $category, 'status' => 'confirmed', 'description' => ucfirst($category).' line', 'amount' => $amount, 'currency' => 'USD', 'incurred_on' => '2026-10-15',
        ])->assertSessionHasNoErrors();
    }

    /**
     * @return array<string, array{0: string, 1: string, 2: string}>
     */
    private function matrix(Operation $operation): array
    {
        $lines = $this->tenant()->runForCompany($this->atlas, fn () => app(CostResponsibility::class)->for($operation->fresh() ?? $operation));

        $matrix = [];
        foreach ($lines as $line) {
            /** @var ResponsibilityLine $line */
            $matrix[$line->element] = [$line->payer, $line->status, $line->reasonKey];
        }

        return $matrix;
    }
}
