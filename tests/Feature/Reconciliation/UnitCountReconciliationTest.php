<?php

declare(strict_types=1);

namespace Tests\Feature\Reconciliation;

use App\Domain\Cargo\Actions\SaveToleranceProfile;
use App\Domain\Cargo\DTOs\ToleranceProfileData;
use App\Domain\Cargo\Enums\ToleranceScope;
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
use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\Port;
use App\Models\ReconciliationRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class UnitCountReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $manager;

    private Operation $urea;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->manager = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->urea = $this->operationFor('Urea, bagged 50 kg');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function operationFor(string $commodity): Operation
    {
        [$cargo, $novo, $mersin] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', $commodity)->sole(),
            Port::query()->where('unlocode', 'RUNVS')->sole(),
            Port::query()->where('unlocode', 'TRMER')->sole(),
        ]);

        return $this->tenant()->runForCompany($this->atlas, function () use ($cargo, $novo, $mersin): Operation {
            $operation = new Operation(['commodity_id' => $cargo->id, 'load_port_id' => $novo->id, 'discharge_port_id' => $mersin->id]);
            $operation->forceFill(['reference' => 'OP-'.uniqid(), 'status' => OperationStatus::Completed, 'status_changed_at' => now()])->save();

            return $operation;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function record(array $data, ?Operation $operation = null): TestResponse
    {
        $operation ??= $this->urea;

        return $this->actingAs($this->manager)->from("/operations/{$operation->ulid}/quantities")->post("/operations/{$operation->ulid}/quantities", array_merge([
            'measured_at' => '2026-09-14T10:00', 'confidence' => 'surveyor',
        ], $data));
    }

    #[Test]
    public function tallies_with_damaged_bags_reconcile_against_the_bill_of_lading_in_pieces(): void
    {
        $this->actingAs($this->manager)->get("/operations/{$this->urea->ulid}/quantities")->assertOk()
            ->assertSee(__('quantities.kinds.discharge_tally'))->assertSee(__('quantities.kinds.load_draft_survey'));
        $coal = $this->operationFor('Steam coal');
        $this->actingAs($this->manager)->get("/operations/{$coal->ulid}/quantities")->assertOk()->assertDontSee(__('quantities.kinds.discharge_tally'));

        // Validation of counts and damage.
        $this->record(['kind' => 'discharge_tally', 'quantity' => '39862', 'unit' => 't'])->assertSessionHasErrors('unit');
        $this->record(['kind' => 'load_draft_survey', 'quantity' => '40000', 'unit' => 'pcs'])->assertSessionHasErrors(['unit' => __('operations.errors.quantity_dimension')]);
        $this->record(['kind' => 'discharge_tally', 'quantity' => '39862.5', 'unit' => 'pcs'])->assertSessionHasErrors(['quantity' => __('quantities.errors.whole_units')]);
        $this->record(['kind' => 'discharge_tally', 'quantity' => '100', 'unit' => 'pcs', 'damaged' => '101'])->assertSessionHasErrors(['damaged' => __('quantities.errors.damaged_range')]);
        $this->record(['kind' => 'bill_of_lading', 'quantity' => '40000', 'unit' => 'pcs', 'damaged' => '3', 'confidence' => 'confirmed'])->assertSessionHasErrors(['damaged' => __('quantities.errors.damaged_only_tally')]);
        $this->assertSame(0, $this->tenant()->runForCompany($this->atlas, fn () => MeasurementEvent::query()->count()));

        $this->actingAs($this->manager)->get("/operations/{$this->urea->ulid}/reconciliation")->assertOk()
            ->assertSee(__('reconciliation.missing.bill_of_lading_count'))->assertSee(__('reconciliation.missing.discharge_tally'));

        $this->tenant()->runForCompany($this->atlas, function (): void {
            app(SaveToleranceProfile::class)(new ToleranceProfileData(ToleranceScope::Operation, '0.05', '0.10', $this->urea->commodity));
            $buyer = Counterparty::factory()->create(['name' => 'Mersin Agro']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $buyer->id, 'type' => CounterpartyType::Buyer])->save();
            $contract = app(SaveContract::class)(new ContractData(type: ContractType::Sales, reference: 'SC-UREA-1', status: ContractStatus::Active, counterparty: $buyer,
                priceBasis: PriceBasis::Fixed, unitPrice: '18.40', priceCurrency: 'USD', priceUnit: UnitOfMeasure::Piece));
            app(LinkContractToOperation::class)->link($this->manager, $contract, $this->urea);
        });

        $this->record(['kind' => 'bill_of_lading', 'quantity' => '40000', 'unit' => 'pcs', 'confidence' => 'confirmed'])->assertSessionHasNoErrors();
        $this->record(['kind' => 'bill_of_lading', 'quantity' => '2000', 'unit' => 't', 'confidence' => 'confirmed'])->assertSessionHasNoErrors();
        $this->record(['kind' => 'discharge_tally', 'quantity' => '39862', 'unit' => 'pcs', 'damaged' => '214'])->assertSessionHasNoErrors();
        $this->record(['kind' => 'discharge_draft_survey', 'quantity' => '1993.1', 'unit' => 't'])->assertSessionHasNoErrors();

        $this->actingAs($this->manager)->get("/operations/{$this->urea->ulid}/quantities")->assertOk()->assertSee(__('quantities.damaged_value', ['count' => 214]));

        $this->actingAs($this->manager)->get("/operations/{$this->urea->ulid}/reconciliation")->assertOk()
            ->assertSee('data-stage="final"', false)
            ->assertSee('-138 pcs', false)
            ->assertSee('$6,108.80', false)
            ->assertSee('data-comparison="weight_outturn_vs_bl"', false)
            ->assertSee(__('reconciliation.damaged_meta', ['count' => 214]))
            ->assertSee(__('reconciliation.notes.valued_at_sales_price'));

        $this->actingAs($this->manager)->post("/operations/{$this->urea->ulid}/reconciliation")->assertSessionHas('status', __('reconciliation.flash.saved'));
        $run = $this->tenant()->runForCompany($this->atlas, fn () => ReconciliationRun::query()->sole());
        $this->assertSame(ReconciliationStrategyKey::UnitCount, $run->strategy);
        $this->assertSame(['-138.000', '6108.8000'], [$run->variance_base, $run->exposure_amount]);
    }
}
