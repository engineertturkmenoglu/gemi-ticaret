<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Vessel\Enums\VesselType;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use App\Models\Vessel;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The live board shows every ship under way with her contracts and progress, what is coming up, and nothing
 * of another company — with money only for a reader who may see money.
 */
final class LiveBoardTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->owner = $this->memberWithRole($this->atlas, SystemRole::Owner);

        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        $this->tenant()->runForCompany($this->atlas, function () use ($coal, $taranto, $iskenderun): void {
            $vessel = Vessel::query()->create(['name' => 'MV Livewire', 'vessel_type' => VesselType::BulkCarrier]);
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-LIVE-1', 'vessel_id' => $vessel->id, 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();

            app(RecordVesselFigure::class)($this->owner, $operation, new VesselFigureData(VesselFigureKind::BillOfLading, '100', UnitOfMeasure::MetricTonne, CarbonImmutable::parse('2026-09-01 10:00', 'UTC'), DataConfidence::Confirmed));
            $buyer = Counterparty::factory()->create(['name' => 'Live Steel Works']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $buyer->id, 'type' => CounterpartyType::Buyer])->save();
            $sale = app(SaveContract::class)(new ContractData(type: ContractType::Sales, reference: 'SAL-LIVE-7', status: ContractStatus::Active, counterparty: $buyer, commodity: $coal));
            app(LinkContractToOperation::class)->link($this->owner, $sale, $operation);

            app(RecordTruckLoad::class)($this->owner, $operation, new TruckLoadData('31 LV 1', WeighbridgeReading::from(null, null, '25', UnitOfMeasure::MetricTonne), CarbonImmutable::parse('2026-09-15 08:00', 'UTC')));

            $planned = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $planned->forceFill(['reference' => 'OP-LIVE-NEXT', 'status' => OperationStatus::Planned, 'status_changed_at' => now(), 'eta_discharge' => '2026-09-20 06:00:00'])->save();
        });

        // Another company's ship under way, which must never appear.
        $foreign = Company::factory()->create();
        $this->tenant()->runForCompany($foreign, function () use ($coal, $taranto, $iskenderun): void {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-FOREIGN-9', 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function the_board_shows_each_ship_under_way_with_its_contracts_and_progress(): void
    {
        $this->actingAs($this->owner)->get('/live')->assertOk()
            ->assertSee('data-live-operation', false)
            ->assertSee('MV Livewire')
            ->assertSee('OP-LIVE-1')
            ->assertSee('SAL-LIVE-7')
            ->assertSee('Live Steel Works')
            ->assertSee('25%') // 25 t of a 100 t bill of lading
            ->assertSee('OP-LIVE-NEXT')
            ->assertSee('data-live-total="demurrage"', false)
            ->assertDontSee('OP-FOREIGN-9');
    }

    #[Test]
    public function money_and_exceptions_follow_the_readers_rights(): void
    {
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get('/live')->assertOk()
            ->assertSee('OP-LIVE-1')
            ->assertDontSee('data-live-total="demurrage"', false);

        $noRoles = $this->memberWithRole($this->atlas);
        $this->actingAs($noRoles)->get('/live')->assertForbidden();
    }
}
