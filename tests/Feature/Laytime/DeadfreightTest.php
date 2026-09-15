<?php

declare(strict_types=1);

namespace Tests\Feature\Laytime;

use App\Domain\Anomaly\Actions\SyncAnomalies;
use App\Domain\Anomaly\Enums\AnomalyRule;
use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Models\Anomaly;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Operation;
use App\Models\Port;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DeadfreightTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function short_loading_is_valued_at_the_freight_rate_as_payable_deadfreight_and_at_cost_against_the_supplier(): void
    {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $atlas = Company::factory()->create();
        $commercial = $this->memberWithRole($atlas, SystemRole::CommercialManager);

        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        [$operation, $owner, $supplier] = $this->tenant()->runForCompany($atlas, function () use ($coal, $taranto, $iskenderun, $commercial): array {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-DF', 'status' => OperationStatus::Discharging, 'status_changed_at' => now(),
                'bl_quantity_base' => '18500000.000', 'bl_quantity_original' => '18500', 'bl_quantity_unit' => 't'])->save();
            $party = function (string $name, CounterpartyType $type): Counterparty {
                $c = Counterparty::factory()->create(['name' => $name]);
                (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $c->id, 'type' => $type])->save();

                return $c;
            };
            $owner = $party('Aurora Maritime', CounterpartyType::Shipowner);
            $supplier = $party('Mediterranean Coal Trading', CounterpartyType::Supplier);
            foreach ([[ContractType::VoyageCharter, $owner, '22.50'], [ContractType::Purchase, $supplier, '110.00']] as [$type, $counterparty, $price]) {
                $contract = app(SaveContract::class)(new ContractData(type: $type, reference: 'DF-'.$type->value, status: ContractStatus::Active, counterparty: $counterparty, commodity: $coal,
                    quantity: '20000', quantityUnit: UnitOfMeasure::MetricTonne, quantityTolerancePct: '5',
                    priceBasis: PriceBasis::Fixed, unitPrice: $price, priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne));
                app(LinkContractToOperation::class)->link($commercial, $contract, $operation);
            }
            app(SyncAnomalies::class)($operation);

            return [$operation, $owner, $supplier];
        });

        $anomalies = $this->tenant()->runForCompany($atlas, fn () => Anomaly::query()->where('operation_id', $operation->id)->where('rule', AnomalyRule::Deadfreight)->with('subject')->get());
        $this->assertCount(2, $anomalies);
        $charter = $anomalies->first(fn (Anomaly $a) => $a->subject?->getAttribute('contract_type') === ContractType::VoyageCharter);
        $purchase = $anomalies->first(fn (Anomaly $a) => $a->subject?->getAttribute('contract_type') === ContractType::Purchase);

        // Minimum 19,000 t, loaded 18,500 t: 500 t × 22.50 USD/t freight
        $this->actingAs($commercial)->get('/cases/create?anomaly='.$charter?->ulid)->assertOk()
            ->assertSee('value="deadfreight" selected', false)
            ->assertSee('value="payable" selected', false)
            ->assertSee('value="11250.0000"', false)
            ->assertSee('<option value="'.$owner->ulid.'" selected>', false);

        // 500 t × 110 USD/t purchase price, claimed from the supplier
        $this->actingAs($commercial)->get('/cases/create?anomaly='.$purchase?->ulid)->assertOk()
            ->assertSee('value="supplier_short_load" selected', false)
            ->assertSee('value="receivable" selected', false)
            ->assertSee('value="55000.0000"', false)
            ->assertSee('<option value="'.$supplier->ulid.'" selected>', false);
        CarbonImmutable::setTestNow();
    }
}
