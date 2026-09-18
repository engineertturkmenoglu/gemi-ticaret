<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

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
 * A list you are looking at can leave as a spreadsheet — with its filters, and with cells that Excel
 * reads as text rather than as formulas.
 */
final class ListExportTest extends TestCase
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
            $operation->forceFill(['reference' => 'OP-CSV-1', 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();
            $this->operation = $operation;

            // A plate that starts with a formula character is the classic spreadsheet injection.
            app(RecordTruckLoad::class)($this->owner, $operation, new TruckLoadData(
                vehicle: '=31 AL 114',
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
    public function operations_and_trips_leave_as_csv_with_their_filters(): void
    {
        $operations = $this->actingAs($this->owner)->get('/operations/export.csv');
        $operations->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('OP-CSV-1', $operations->streamedContent());

        $filtered = $this->actingAs($this->owner)->get('/operations/export.csv?status=completed');
        $this->assertStringNotContainsString('OP-CSV-1', $filtered->streamedContent(), 'The filter travels with the export.');

        $trips = $this->actingAs($this->owner)->get("/operations/{$this->operation->ulid}/trips/export.csv");
        $trips->assertOk();
        $content = $trips->streamedContent();
        $this->assertStringContainsString("'=31 AL 114", $content, 'A cell that looks like a formula is quoted, not executed.');
        $this->assertStringContainsString('30000.000', $content);
    }

    #[Test]
    public function an_export_obeys_the_same_permissions_and_tenant_boundary_as_the_list(): void
    {
        // The export is the list: whoever may open one may download the other, and nobody else.
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->assertSame(
            $this->actingAs($field)->get('/operations')->getStatusCode(),
            $this->actingAs($field)->get('/operations/export.csv')->getStatusCode(),
        );

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get("/operations/{$this->operation->ulid}/trips/export.csv")->assertNotFound();
        $this->assertStringNotContainsString('OP-CSV-1',
            $this->actingAs($intruder)->get('/operations/export.csv')->streamedContent(),
            'Another company\'s operations are not in our spreadsheet.');
    }
}
