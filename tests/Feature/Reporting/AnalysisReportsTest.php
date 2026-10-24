<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Cases\Actions\OpenCase;
use App\Domain\Cases\Actions\RecordRecovery;
use App\Domain\Cases\Actions\TransitionCase;
use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Finance\Actions\SyncDerivedCosts;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Logistics\Actions\RecordTruckArrival;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckArrivalData;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Actions\RecordVesselFigure;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStage;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reporting\Enums\ReportWindow;
use App\Domain\Reporting\Services\CarrierScorecardReport;
use App\Domain\Reporting\Services\DemurrageClaimsReport;
use App\Domain\Reporting\Services\ProfitabilityReport;
use App\Domain\Reporting\Services\TransitLossReport;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Contract;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Invoice;
use App\Models\LaytimeCalculation;
use App\Models\Operation;
use App\Models\OperationStatusChange;
use App\Models\Port;
use App\Models\SofEvent;
use App\Models\SofEventType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Database\Seeders\ReferenceSofEventTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The analysis reports on a small company whose every figure can be worked out by hand: one finished trading
 * operation (1,000 t bought at 120 and sold at 132.50 USD, 10,000 USD of port dues), one discharging operation
 * with three truck trips, laytime under the sale and under the purchase, a weather stoppage and one claim.
 */
final class AnalysisReportsTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class, ReferenceSofEventTypesSeeder::class]);
        $this->atlas = Company::factory()->create(['reporting_currency' => 'USD', 'default_timezone' => 'UTC']);
        $this->finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);

        $this->build($this->atlas, $this->finance, 'Anadolu Lojistik', 'OP-REP');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function profitability_reads_each_finished_operation_through_its_own_result(): void
    {
        $report = $this->tenant()->runForCompany($this->atlas, fn () => app(ProfitabilityReport::class)->for(ReportWindow::TwelveMonths, true));

        // Revenue 132,500; cargo 120,000 + port dues 10,000 → 2,500 (1.89 %).
        $this->assertSame([1, '1000.000', '132500.0000', '2500.0000', '1.89'], [
            $report['total']['count'], (string) $report['total']['tonnes'], $report['total']['revenue']?->toStorage(),
            $report['total']['result']?->toStorage(), (string) $report['total']['margin'],
        ]);
        // Per tonne: 132.50 price, 120.00 cargo, 10.00 port, 2.50 result.
        $perTonne = $report['perTonne'];
        $this->assertNotNull($perTonne);
        $this->assertSame(['132.5000', '120.0000', '10.0000', '0.0000', '2.5000'], [
            $perTonne['price']?->toStorage(), $perTonne['blocks']['cargo']->toStorage(), $perTonne['blocks']['port']->toStorage(),
            $perTonne['blocks']['freight']->toStorage(), $perTonne['result']?->toStorage(),
        ]);
        $this->assertSame(['Iskenderun Steel Works', 'ITTAR → TRISK'], [$report['byBuyer'][0]['label'], $report['byRoute'][0]['label']]);
        $this->assertSame([], $report['unconverted']);

        // Without money nothing is gathered: counts and tonnes only.
        $quiet = $this->tenant()->runForCompany($this->atlas, fn () => app(ProfitabilityReport::class)->for(ReportWindow::TwelveMonths, false));
        $this->assertSame([1, null, null], [$quiet['total']['count'], $quiet['total']['revenue'], $quiet['perTonne']]);

        $this->actingAs($this->finance)->get('/reports/profitability')->assertOk()
            ->assertSee('data-per-tonne', false)->assertSee('$132.50', false)->assertSee('$2,500.00', false)->assertSee('OP-REP-1');
    }

    #[Test]
    public function the_carrier_scorecard_and_transit_loss_follow_the_weighbridge(): void
    {
        $card = $this->tenant()->runForCompany($this->atlas, fn () => app(CarrierScorecardReport::class)->for(ReportWindow::TwelveMonths, true));
        $carrier = $card['carriers'][0];

        // 75 t loaded, 80 kg short: −0.107 %. 40 points × 0.107/0.5 = 8.56 off → 91, grade A.
        $this->assertSame(['Anadolu Lojistik', 3, 3, '75000.000', '-80.000', '-0.107', 0, 91, 'A'], [
            $carrier['name'], $carrier['trips'], $carrier['delivered'], $carrier['loaded']->toStorage(), $carrier['loss']->toStorage(),
            (string) $carrier['lossPct'], $carrier['beyond'], $carrier['score'], $carrier['grade'],
        ]);

        $loss = $this->tenant()->runForCompany($this->atlas, fn () => app(TransitLossReport::class)->for(ReportWindow::TwelveMonths));
        $this->assertSame([3, '75000.000', '-80.000', '-0.107'], [
            $loss['total']['trips'], $loss['total']['port']->toStorage(), $loss['total']['loss']->toStorage(), (string) $loss['total']['pct'],
        ]);
        $september = collect($loss['months'])->firstWhere('key', '2026-09');
        $this->assertSame(3, $september['trips'] ?? null);
        $this->assertSame('Steam coal', $loss['commodities'][0]['label']);

        $this->actingAs($this->finance)->get('/reports/carriers')->assertOk()
            ->assertSee('data-grade="A"', false)->assertSee('Anadolu Lojistik')->assertSee('data-grade-rule', false);
        $this->actingAs($this->finance)->get('/reports/transit-loss')->assertOk()->assertSee('data-loss-chart', false);
    }

    #[Test]
    public function demurrage_follows_each_contracts_direction_and_claims_show_what_came_back(): void
    {
        $report = $this->tenant()->runForCompany($this->atlas, fn () => app(DemurrageClaimsReport::class)->for(ReportWindow::TwelveMonths, true));

        // 1,200 owed to us under the sale, 600 we pay under the purchase; 15 h + 5 h on demurrage.
        $this->assertSame(['600.0000', '1200.0000', 1200], [
            $report['laytime']['demurragePaid']?->toStorage(), $report['laytime']['demurrageEarned']?->toStorage(), $report['laytime']['minutesOnDemurrage'],
        ]);
        $this->assertSame(['weather_stoppage', 180, false], [$report['causes'][0]['type']->code, $report['causes'][0]['minutes'], $report['causes'][0]['counts']]);

        // Claimed 1,000, recovered 400 → 40 %.
        $claims = $report['claims']['receivable'];
        $this->assertSame([1, '1000.0000', '400.0000', '40.0'], [$claims['count'], $claims['claimed']?->toStorage(), $claims['recovered']?->toStorage(), (string) $claims['recoveryPct']]);

        $this->actingAs($this->finance)->get('/reports/demurrage')->assertOk()
            ->assertSee('data-causes', false)->assertSee('$1,200.00', false)->assertSee('data-funnel', false);
    }

    #[Test]
    public function money_is_only_shown_to_readers_with_finance_rights(): void
    {
        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);

        foreach (['/reports', '/reports/profitability', '/reports/carriers', '/reports/demurrage', '/reports/transit-loss'] as $path) {
            $this->actingAs($operations)->get($path)->assertOk()->assertSee('data-money-hidden', false);
        }
        $this->actingAs($operations)->get('/reports/profitability')->assertDontSee('$132.50', false)->assertDontSee('$2,500.00', false)->assertSee('OP-REP-1');
        $this->actingAs($operations)->get('/reports/demurrage')->assertDontSee('$1,200.00', false);
        $this->actingAs($operations)->get('/reports/carriers')->assertDontSee('data-carrier-invoices', false);

        // The spreadsheet leaves the amount columns out as well.
        $csv = $this->actingAs($operations)->get('/reports/profitability/export.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString('OP-REP-1', $csv);
        $this->assertStringNotContainsString('132500', $csv);
        $this->assertStringContainsString('132500', $this->actingAs($this->finance)->get('/reports/profitability/export.csv')->streamedContent());
    }

    #[Test]
    public function reports_need_their_permission_and_exports_their_own(): void
    {
        $logistics = $this->memberWithRole($this->atlas, SystemRole::LogisticsCoordinator);
        $this->actingAs($logistics)->get('/reports')->assertForbidden();
        $this->actingAs($logistics)->get('/reports/carriers')->assertForbidden();
        $this->actingAs($logistics)->get('/reports/carriers/export.csv')->assertForbidden();

        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $this->actingAs($executive)->get('/reports')->assertOk()->assertSee('data-report-hub', false);
        foreach (['profitability', 'carriers', 'demurrage', 'transit-loss'] as $report) {
            $response = $this->actingAs($executive)->get("/reports/{$report}/export.csv")->assertOk();
            $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));
        }

        // An unknown period falls back to the last twelve months; a filter value from nowhere matches nothing.
        $this->actingAs($this->finance)->get('/reports/transit-loss?window=forever')->assertSessionHasErrors('window');
        $this->actingAs($this->finance)->get('/reports/transit-loss?carrier=01HZZZZZZZZZZZZZZZZZZZZZZZ')->assertOk()->assertSee(__('reports.loss.empty'));
    }

    #[Test]
    public function another_companys_operations_and_carriers_never_appear(): void
    {
        $other = Company::factory()->create(['reporting_currency' => 'USD', 'default_timezone' => 'UTC']);
        $otherFinance = $this->memberWithRole($other, SystemRole::FinanceManager);
        $this->build($other, $otherFinance, 'Foreign Haulage', 'OP-ELSEWHERE');

        foreach (['/reports/profitability', '/reports/carriers', '/reports/demurrage', '/reports/transit-loss'] as $path) {
            $this->actingAs($this->finance)->get($path)->assertOk()->assertDontSee('Foreign Haulage')->assertDontSee('OP-ELSEWHERE');
        }
        $this->assertStringNotContainsString('Foreign Haulage', $this->actingAs($this->finance)->get('/reports/carriers/export.csv')->streamedContent());

        // Their carrier's id in our filter finds nothing of theirs.
        $foreign = $this->tenant()->runForCompany($other, fn () => Counterparty::query()->where('name', 'Foreign Haulage')->sole());
        $this->actingAs($this->finance)->get('/reports/transit-loss?carrier='.$foreign->ulid)->assertOk()->assertSee(__('reports.loss.empty'));

        $card = $this->tenant()->runForCompany($this->atlas, fn () => app(CarrierScorecardReport::class)->for(ReportWindow::All, true));
        $this->assertSame(['Anadolu Lojistik'], array_column($card['carriers'], 'name'));
    }

    /**
     * One company's whole fixture: a finished trading operation and a discharging one with three trips.
     */
    private function build(Company $company, User $actor, string $carrierName, string $prefix): void
    {
        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        [$finished, $sales, $carrier] = $this->tenant()->runForCompany($company, function () use ($actor, $coal, $taranto, $iskenderun, $carrierName, $prefix): array {
            $party = function (string $name, CounterpartyType $type): Counterparty {
                $party = Counterparty::factory()->create(['name' => $name]);
                (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $party->id, 'type' => $type])->save();

                return $party;
            };
            $buyer = $party('Iskenderun Steel Works', CounterpartyType::Buyer);
            $carrier = $party($carrierName, CounterpartyType::Carrier);

            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => $prefix.'-1', 'status' => OperationStatus::Discharging, 'status_changed_at' => now(), 'bl_date' => '2026-09-05', 'buyer_id' => $buyer->id])->save();

            $save = app(SaveContract::class);
            $link = app(LinkContractToOperation::class);
            $purchase = $save(new ContractData(type: ContractType::Purchase, reference: $prefix.'-PUR', status: ContractStatus::Active,
                counterparty: $party('Mediterranean Coal Trading', CounterpartyType::Supplier), commodity: $coal,
                priceBasis: PriceBasis::Fixed, unitPrice: '120.0000', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne));
            $sales = $save(new ContractData(type: ContractType::Sales, reference: $prefix.'-SAL', status: ContractStatus::Active,
                counterparty: $buyer, commodity: $coal,
                priceBasis: PriceBasis::Fixed, unitPrice: '132.5000', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne));
            $link->link($actor, $purchase, $operation);
            $link->link($actor, $sales, $operation);
            app(RecordVesselFigure::class)($actor, $operation, new VesselFigureData(
                VesselFigureKind::BillOfLading, '1000', UnitOfMeasure::MetricTonne, CarbonImmutable::parse('2026-09-05 10:00', 'UTC'), DataConfidence::Confirmed));

            // The trips run on a second operation, so the first one's result stays on its bill of lading.
            $running = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $running->forceFill(['reference' => $prefix.'-2', 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();
            $load = app(RecordTruckLoad::class);
            $arrive = app(RecordTruckArrival::class);
            foreach ([['31 AL 1', '30', '29.940'], ['31 AL 2', '20', '19.980'], ['31 AL 3', '25', '25']] as $i => [$plate, $out, $in]) {
                // Trips of this morning: well inside the 24-hour transit norm, so none is ever found stuck.
                $at = CarbonImmutable::parse('2026-09-17 06:00', 'UTC')->addHours($i * 2);
                $leg = $load($actor, $running, new TruckLoadData($plate, WeighbridgeReading::from(null, null, $out, UnitOfMeasure::MetricTonne), $at, carrier: $carrier));
                $arrive($actor, $leg, new TruckArrivalData(WeighbridgeReading::from(null, null, $in, UnitOfMeasure::MetricTonne), $at->addHour()));
            }

            return [$operation, $sales, $carrier];
        });

        // Port dues entered by hand, the sales invoice issued, the derived costs built.
        $this->actingAs($actor)->from("/operations/{$finished->ulid}/costs")->post("/operations/{$finished->ulid}/costs", [
            'category' => 'port_charges', 'status' => 'confirmed', 'description' => 'Port dues', 'amount' => '10000', 'currency' => 'USD', 'incurred_on' => '2026-09-10',
        ])->assertSessionHasNoErrors();
        $this->actingAs($actor)->from('/invoices')->post("/operations/{$finished->ulid}/invoices/generate", [
            'contract' => $sales->ulid, 'stage' => 'provisional',
        ])->assertSessionHasNoErrors();
        $invoice = $this->tenant()->runForCompany($company, fn () => Invoice::query()->where('operation_id', $finished->id)->latest('id')->sole());
        $this->actingAs($actor)->from("/invoices/{$invoice->ulid}")->post("/invoices/{$invoice->ulid}/transition", ['status' => 'issued'])->assertSessionHasNoErrors();

        $this->tenant()->runForCompany($company, function () use ($actor, $finished, $sales, $carrier): void {
            app(SyncDerivedCosts::class)($actor, $finished);

            // Finished: the status history says when.
            $finished->forceFill(['status' => OperationStatus::Completed, 'status_changed_at' => now()])->save();
            (new OperationStatusChange)->forceFill([
                'operation_id' => $finished->id, 'from_status' => OperationStatus::Discharging, 'to_status' => OperationStatus::Completed,
                'changed_by_user_id' => $actor->id, 'changed_at' => CarbonImmutable::parse('2026-09-15 12:00', 'UTC'),
            ])->save();

            // Laytime after the costs were built, so the result above is the one hand-worked.
            $purchase = Contract::query()->where('contract_type', ContractType::Purchase)->where('reference', 'like', '%-PUR')->sole();
            foreach ([['discharge', $sales->id, 900, '1200.0000'], ['load', $purchase->id, 300, '600.0000']] as [$side, $contract, $minutes, $amount]) {
                (new LaytimeCalculation)->forceFill([
                    'operation_id' => $finished->id, 'port_side' => $side, 'contract_id' => $contract,
                    'engine_version' => 'test', 'stage' => ReconciliationStage::Final, 'input_hash' => str_repeat('a', 64), 'fingerprint' => str_repeat($side[0], 64),
                    'laytime_commenced_at' => '2026-09-08 06:00:00', 'ended_at' => '2026-09-10 06:00:00',
                    'allowed_minutes' => 2880, 'used_minutes' => 2880 + $minutes, 'remaining_minutes' => 0,
                    'demurrage_minutes' => $minutes, 'despatch_minutes' => 0,
                    'demurrage_amount' => $amount, 'despatch_amount' => null, 'currency' => 'USD',
                    'confidence' => DataConfidence::Calculated, 'inputs' => [], 'result' => [],
                ])->save();
            }

            $weather = SofEventType::query()->withoutGlobalScopes()->where('code', 'weather_stoppage')->whereNull('company_id')->sole();
            (new SofEvent)->forceFill([
                'operation_id' => $finished->id, 'sof_event_type_id' => $weather->id, 'port_side' => 'discharge',
                'occurred_at' => '2026-09-09 01:00:00', 'ended_at' => '2026-09-09 04:00:00', 'confidence' => DataConfidence::Confirmed,
            ])->save();

            $case = app(OpenCase::class)($actor, $finished, new CaseData(
                type: CaseType::CarrierLoss, title: 'Short delivery', currency: 'USD', counterparty: $carrier, amountClaimed: '1000', direction: ClaimDirection::Receivable,
            ));
            app(TransitionCase::class)($actor, $case, CaseStatus::Submitted);
            app(RecordRecovery::class)($actor, $case, '400', CarbonImmutable::parse('2026-09-16', 'UTC'));
        });
    }
}
