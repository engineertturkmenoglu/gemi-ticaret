<?php

declare(strict_types=1);

namespace Tests\Feature\Ui;

use App\Domain\Finance\Actions\SaveCost;
use App\Domain\Finance\DTOs\CostData;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\CostStatus;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Models\Commodity;
use App\Models\Company;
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
 * What a phone actually needs, kept honest: a trip row shows what it says and hides what it rarely
 * needs, the operation bar can shrink inside a row instead of pushing the page sideways, and a wide
 * table scrolls instead of wrapping every label into a column of single words.
 *
 * These were found by walking every screen at 375 and 768 px and measuring; the markers below are
 * what the fixes hang on, so a later change cannot quietly undo them.
 */
final class ResponsiveHooksTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $owner;

    private Operation $operation;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->owner = $this->memberWithRole($this->atlas, SystemRole::Owner);

        $this->tenant()->runForCompany($this->atlas, function (): void {
            $operation = new Operation([
                'commodity_id' => Commodity::query()->withoutGlobalScopes()->where('name', 'Steam coal')->sole()->id,
                'load_port_id' => Port::query()->withoutGlobalScopes()->where('unlocode', 'ITTAR')->sole()->id,
                'discharge_port_id' => Port::query()->withoutGlobalScopes()->where('unlocode', 'TRISK')->sole()->id,
            ]);
            $operation->forceFill(['reference' => 'OP-UI-1', 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();
            $this->operation = $operation;

            // A cost, so the summary table on that screen actually has rows to lay out.
            app(SaveCost::class)($this->owner, $operation, new CostData(
                category: CostCategory::PortCharges,
                status: CostStatus::Confirmed,
                description: 'Port dues',
                amount: '1000',
                currency: 'USD',
                incurredOn: CarbonImmutable::parse('2026-09-15', 'UTC'),
            ));

            app(RecordTruckLoad::class)($this->owner, $operation, new TruckLoadData(
                vehicle: '31 AL 114',
                reading: WeighbridgeReading::from(null, null, '30', UnitOfMeasure::MetricTonne),
                measuredAt: CarbonImmutable::parse('2026-09-16 06:00', 'UTC'),
            ));
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function a_trip_row_keeps_its_rare_controls_behind_one_button(): void
    {
        $this->actingAs($this->owner)->get("/operations/{$this->operation->ulid}/trips")->assertOk()
            ->assertSee('data-trip-actions', false)
            ->assertSee('31 AL 114')
            // Correcting a weight and attaching a photo are in the page, but not in the row at rest.
            ->assertSee('x-show="actions"', false);
    }

    #[Test]
    public function the_operation_bar_can_shrink_inside_a_row(): void
    {
        // Without min-w-0 a flex item never shrinks below its content and the page scrolls sideways.
        $this->actingAs($this->owner)->get("/operations/{$this->operation->ulid}/trips")->assertOk()
            ->assertSee('w-full min-w-0 space-y-3', false);
    }

    #[Test]
    public function wide_tables_scroll_instead_of_wrapping_every_label(): void
    {
        $this->actingAs($this->owner)->get("/operations/{$this->operation->ulid}/costs")->assertOk()
            ->assertSee('overflow-x-auto', false)
            ->assertSee('min-w-[34rem]', false);
    }
}
