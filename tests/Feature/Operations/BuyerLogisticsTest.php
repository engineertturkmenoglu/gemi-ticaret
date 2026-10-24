<?php

declare(strict_types=1);

namespace Tests\Feature\Operations;

use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\Incoterm;
use App\Domain\Contract\Enums\InlandLogistics;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Actions\RecordDischargeReport;
use App\Domain\Operation\Actions\VoidDischargeReport;
use App\Domain\Operation\DTOs\DischargeReportData;
use App\Domain\Operation\Enums\DischargeReportSource;
use App\Domain\Operation\Enums\LogisticsModel;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Exceptions\InvalidDischargeReport;
use App\Domain\Operation\Services\OperationLogistics;
use App\Domain\Operation\Services\OperationProgressReport;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\DischargeReport;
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
 * A cargo bought FOB Novorossiysk and sold CFR Iskenderun is collected at the port by its buyer: no trucks of ours,
 * so the discharge is followed through the port's own discharge reports, and the screens say whose logistics it is.
 */
final class BuyerLogisticsTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $manager;

    private Operation $operation;

    private Commodity $coal;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-10-20 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->manager = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);

        [$this->coal, $novorossiysk, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        $this->operation = $this->tenant()->runForCompany($this->atlas, function () use ($novorossiysk, $iskenderun): Operation {
            $operation = new Operation(['commodity_id' => $this->coal->id, 'load_port_id' => $novorossiysk->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-CFR-1', 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();
            app(RecordVesselFigure::class)($this->manager, $operation, new VesselFigureData(VesselFigureKind::BillOfLading, '10000', UnitOfMeasure::MetricTonne, CarbonImmutable::parse('2026-10-05 10:00', 'UTC'), DataConfidence::Confirmed));
            $this->link($operation, $this->sale('SAL-CFR', Incoterm::CFR, dischargeRate: '8000'));

            return $operation;
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function the_incoterm_decides_who_trucks_unless_the_contract_says_so(): void
    {
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $this->assertSame(InlandLogistics::Buyer, $this->sale('S-FOB', Incoterm::FOB)->effectiveInlandLogistics());
            $this->assertSame(InlandLogistics::Buyer, $this->sale('S-CIF', Incoterm::CIF)->effectiveInlandLogistics());
            $this->assertSame(InlandLogistics::Ours, $this->sale('S-DAP', Incoterm::DAP)->effectiveInlandLogistics());
            $this->assertSame(InlandLogistics::Ours, $this->sale('S-NONE', null)->effectiveInlandLogistics(), 'no term: the long-standing assumption');
            $stated = $this->sale('S-CFR-OURS', Incoterm::CFR, InlandLogistics::Ours);
            $this->assertSame(InlandLogistics::Ours, $stated->effectiveInlandLogistics());
            $this->assertTrue($stated->inlandLogisticsStated());

            $purchase = app(SaveContract::class)(new ContractData(type: ContractType::Purchase, reference: 'P-FOB', status: ContractStatus::Active,
                counterparty: $this->party('Black Sea Coal', CounterpartyType::Supplier), commodity: $this->coal, incoterm: Incoterm::FOB, inlandLogistics: InlandLogistics::Buyer));
            $this->assertNull($purchase->effectiveInlandLogistics(), 'only a sale says who trucks inland');
            $this->assertNull($purchase->inland_logistics);
        });
    }

    #[Test]
    public function the_operation_reads_its_logistics_from_its_sales(): void
    {
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $logistics = app(OperationLogistics::class);
            $this->assertSame(LogisticsModel::Buyer, $logistics->for($this->operation->fresh() ?? $this->operation));

            $this->link($this->operation, $this->sale('SAL-DAP', Incoterm::DAP));
            $this->assertSame(LogisticsModel::Mixed, $logistics->for($this->operation->fresh() ?? $this->operation));

            $bare = new Operation(['commodity_id' => $this->coal->id, 'load_port_id' => $this->operation->load_port_id, 'discharge_port_id' => $this->operation->discharge_port_id]);
            $bare->forceFill(['reference' => 'OP-BARE', 'status' => OperationStatus::Planned, 'status_changed_at' => now()])->save();
            $this->assertSame(LogisticsModel::Ours, $logistics->for($bare), 'no sale yet: our trucks, as always');
        });
    }

    #[Test]
    public function the_discharge_is_measured_by_the_ports_reports_when_nobody_of_ours_weighs_it(): void
    {
        $this->tenant()->runForCompany($this->atlas, function (): void {
            foreach ([['2026-10-19 06:00', '2000'], ['2026-10-19 16:00', '4000'], ['2026-10-20 10:00', '7000']] as [$at, $tonnes]) {
                $this->report($at, $tonnes);
            }
        });

        $progress = $this->tenant()->runForCompany($this->atlas, fn () => app(OperationProgressReport::class)->for($this->operation->fresh() ?? $this->operation));

        $this->assertSame(['discharge_report', LogisticsModel::Buyer], [$progress->dischargedSource, $progress->logistics]);
        $this->assertSame('7000000.000', $progress->discharged->toStorage());
        $this->assertSame('70.0', $progress->progressPct?->toString());
        // At 19 Oct 12:00 the last report said 2,000 t, so 5,000 t came off in the last 24 hours.
        $this->assertSame('5000000.000', $progress->last24Hours->toStorage());
        // 5,000 t between the first report (19 Oct 06:00) and the last (20 Oct 10:00): 28 h → 4,285.714 t/day.
        $this->assertSame('4285714.286', $progress->averagePerDay?->toStorage());
        $this->assertSame(DataConfidence::Imported, $progress->dischargedConfidence);
        // 3,000 t left at 5,000 t/day: 14 h 24 min from now.
        $this->assertSame('2026-10-21 02:24', $progress->estimatedCompletion?->format('Y-m-d H:i'));
        $this->assertTrue($progress->isBehindRequiredRate(), '5,000 t in 24 h against the 8,000 t/day the sale requires');
    }

    #[Test]
    public function a_cumulative_report_must_fit_between_its_neighbours_and_a_void_takes_it_out(): void
    {
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $this->report('2026-10-19 06:00', '2000');
            $later = $this->report('2026-10-20 06:00', '6000');

            foreach ([['2026-10-19 12:00', '1500', 'quantities.reports.errors.below_previous'], ['2026-10-19 12:00', '6500', 'quantities.reports.errors.above_next'], ['2026-10-21 06:00', '8000', 'quantities.reports.errors.future']] as [$at, $tonnes, $key]) {
                try {
                    $this->report($at, $tonnes);
                    $this->fail("{$tonnes} t at {$at} should have been refused");
                } catch (InvalidDischargeReport $e) {
                    $this->assertSame($key, $e->translationKey);
                }
            }

            app(VoidDischargeReport::class)($this->manager, $later, 'Agent sent the wrong hold totals');
            $progress = app(OperationProgressReport::class)->for($this->operation->fresh() ?? $this->operation);
            $this->assertSame('2000000.000', $progress->discharged->toStorage());
            $this->assertSame('Agent sent the wrong hold totals', $later->fresh()?->void_reason);
        });
    }

    #[Test]
    public function the_screens_record_reports_and_say_whose_logistics_it_is(): void
    {
        $this->actingAs($this->manager)->from("/operations/{$this->operation->ulid}/quantities")
            ->post("/operations/{$this->operation->ulid}/discharge-reports", [
                'report_reported_at' => '2026-10-20 11:00', // port time, UTC+3
                'report_cumulative' => '3500', 'report_unit' => 't', 'report_source' => 'stevedore',
            ])->assertSessionHasErrors('report_reported_at');

        $this->actingAs($this->manager)->post("/operations/{$this->operation->ulid}/discharge-reports", [
            'report_reported_at' => '2026-10-20T11:00', 'report_cumulative' => '3500', 'report_unit' => 't', 'report_source' => 'stevedore',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $report = $this->tenant()->runForCompany($this->atlas, fn () => DischargeReport::query()->sole());
        $this->assertSame(['2026-10-20 08:00:00', '3500000.000', DataConfidence::Imported], [$report->reported_at->format('Y-m-d H:i:s'), $report->cumulative_base, $report->confidence]);

        $this->actingAs($this->manager)->get("/operations/{$this->operation->ulid}/quantities")->assertOk()
            ->assertSee('data-discharge-reports', false)->assertSee(__('operations.logistics.models.buyer'));
        $this->actingAs($this->manager)->get("/operations/{$this->operation->ulid}")->assertOk()
            ->assertSee('data-progress-source="discharge_report"', false)->assertSee('data-logistics="buyer"', false);
        $this->actingAs($this->manager)->get("/operations/{$this->operation->ulid}/trips")->assertOk()
            ->assertSee('data-logistics-note="buyer"', false);

        // Another company can neither void nor add to this operation's reports.
        [$foreign, $intruder] = $this->companyWithMember();
        $this->grantRoles($foreign, $intruder, SystemRole::Owner);
        $this->actingAs($intruder)->post("/discharge-reports/{$report->ulid}/void", ['reason' => 'Not ours to judge'])->assertNotFound();
        $this->actingAs($intruder)->post("/operations/{$this->operation->ulid}/discharge-reports", [
            'report_reported_at' => '2026-10-20T11:30', 'report_cumulative' => '3600', 'report_unit' => 't', 'report_source' => 'agent',
        ])->assertNotFound();
    }

    private function report(string $at, string $tonnes): DischargeReport
    {
        return app(RecordDischargeReport::class)($this->manager, $this->operation, new DischargeReportData(
            $tonnes, UnitOfMeasure::MetricTonne, CarbonImmutable::parse($at, 'UTC'), DischargeReportSource::Agent,
        ));
    }

    private function sale(string $reference, ?Incoterm $incoterm, ?InlandLogistics $logistics = null, ?string $dischargeRate = null): Contract
    {
        return app(SaveContract::class)(new ContractData(type: ContractType::Sales, reference: $reference, status: ContractStatus::Active,
            counterparty: $this->party('Buyer '.$reference, CounterpartyType::Buyer), commodity: $this->coal, incoterm: $incoterm,
            dischargeRate: $dischargeRate, dischargeRateUnit: $dischargeRate !== null ? UnitOfMeasure::MetricTonne : null, inlandLogistics: $logistics));
    }

    private function link(Operation $operation, Contract $contract): void
    {
        app(LinkContractToOperation::class)->link($this->manager, $contract, $operation);
    }

    private function party(string $name, CounterpartyType $type): Counterparty
    {
        $party = Counterparty::factory()->create(['name' => $name]);
        (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $party->id, 'type' => $type])->save();

        return $party;
    }
}
