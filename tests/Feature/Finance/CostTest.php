<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Cases\Actions\OpenCase;
use App\Domain\Cases\Actions\RecordAgreement;
use App\Domain\Cases\Actions\RecordRecovery;
use App\Domain\Cases\Actions\TransitionCase;
use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Finance\Actions\SyncDerivedCosts;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\CostSource;
use App\Domain\Finance\Enums\CostStatus;
use App\Domain\Finance\Services\CarrierRateResolver;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\TransportMode;
use App\Models\CarrierRate;
use App\Models\CaseFile;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Cost;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\CurrencyRate;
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

final class CostTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $finance;

    private Operation $operation;

    private Counterparty $carrier;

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
            $operation->forceFill(['reference' => 'OP-COST', 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();

            $this->carrier = Counterparty::factory()->create(['name' => 'Anadolu Lojistik']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $this->carrier->id, 'type' => CounterpartyType::Carrier])->save();

            $load = app(RecordTruckLoad::class);
            foreach ([['31 AL 1', '30'], ['31 AL 2', '31'], ['31 AL 3', '32']] as $i => [$plate, $tonnes]) {
                $load($this->finance, $operation, new TruckLoadData($plate, WeighbridgeReading::from(null, null, $tonnes, UnitOfMeasure::MetricTonne),
                    CarbonImmutable::parse('2026-09-16 06:00', 'UTC')->addHours($i), carrier: $this->carrier));
            }

            return $operation;
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, string>  $overrides
     */
    private function tariff(array $overrides = [], ?User $actor = null): TestResponse
    {
        return $this->actingAs($actor ?? $this->finance)->from('/logistics/carrier-rates')->post('/logistics/carrier-rates', array_merge([
            'carrier' => $this->carrier->ulid, 'mode' => 'truck', 'basis' => 'per_tonne', 'amount' => '12.00', 'currency' => 'USD', 'valid_from' => '2026-01-01',
        ], $overrides));
    }

    private function costs(): Collection
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => Cost::query()->orderBy('id')->get());
    }

    private function sync(): array
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => app(SyncDerivedCosts::class)($this->finance, $this->operation));
    }

    #[Test]
    public function the_most_specific_valid_tariff_applies_and_expected_inland_cost_follows_the_trips(): void
    {
        $coal = $this->tenant()->runAsSystem(fn () => Commodity::query()->where('name', 'Steam coal')->sole());
        $iskenderun = $this->tenant()->runAsSystem(fn () => Port::query()->where('unlocode', 'TRISK')->sole());

        $this->tariff()->assertSessionHasNoErrors();
        $this->tariff(['amount' => '12.50', 'commodity' => $coal->ulid, 'discharge_port' => $iskenderun->ulid])->assertSessionHasNoErrors();
        $this->tariff(['amount' => '20.00', 'valid_from' => '2025-01-01', 'valid_to' => '2025-12-31'])->assertSessionHasNoErrors();
        $this->tariff(['amount' => '0'])->assertSessionHasErrors('amount');
        $this->tariff(['valid_to' => '2025-12-31'])->assertSessionHasErrors(['valid_to' => __('finance.errors.validity')]);

        $chosen = $this->tenant()->runForCompany($this->atlas, fn () => app(CarrierRateResolver::class)->resolve(
            $this->carrier, TransportMode::Truck, CarbonImmutable::parse('2026-09-16', 'UTC'), $coal, null, $iskenderun,
        ));
        $this->assertSame('12.5000', $chosen?->amount);
        $expired = $this->tenant()->runForCompany($this->atlas, fn () => app(CarrierRateResolver::class)->resolve($this->carrier, TransportMode::Rail, CarbonImmutable::parse('2026-09-16', 'UTC')));
        $this->assertNull($expired, 'Another mode has no tariff.');

        // 93 t at 12.50 USD
        $counts = $this->sync();
        $inland = $this->costs()->firstWhere('category', CostCategory::InlandTransport);
        $this->assertSame(['1162.5000', 'USD', '93000.000'], [$inland?->amount, $inland?->currency, $inland?->quantity_base]);
        $this->assertSame([CostSource::CarrierRate, CostStatus::Estimated, $this->carrier->id], [$inland?->source, $inland?->status, $inland?->counterparty_id]);
        $this->assertSame(['written' => 1, 'removed' => 0], $counts);

        // Running it again rewrites the same line instead of adding one.
        $this->assertSame(['written' => 1, 'removed' => 0], $this->sync());
        $this->assertCount(1, $this->costs());

        // A per-trip tariff with a minimum charge applies per trip.
        $this->tariff(['basis' => 'per_trip', 'amount' => '400', 'minimum_charge' => '450', 'commodity' => $coal->ulid, 'discharge_port' => $iskenderun->ulid, 'valid_from' => '2026-09-15'])->assertSessionHasNoErrors();
        $this->sync();
        $this->assertSame('1350.0000', $this->costs()->firstWhere('category', CostCategory::InlandTransport)?->amount);
    }

    #[Test]
    public function claims_become_costs_and_credits_and_manual_lines_are_summed_per_currency(): void
    {
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $owner = Counterparty::factory()->create(['name' => 'Aurora Maritime']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $owner->id, 'type' => CounterpartyType::Shipowner])->save();
            $payable = app(OpenCase::class)($this->finance, $this->operation, new CaseData(
                type: CaseType::Demurrage, title: 'Owners demurrage', currency: 'USD', counterparty: $owner, amountClaimed: '1500', direction: ClaimDirection::Payable,
            ));
            app(TransitionCase::class)($this->finance, $payable, CaseStatus::Submitted);
            app(RecordAgreement::class)($this->finance, $payable, '1350', CarbonImmutable::parse('2026-09-17', 'UTC'));

            $receivable = app(OpenCase::class)($this->finance, $this->operation, new CaseData(
                type: CaseType::CarrierLoss, title: 'Short delivery', currency: 'USD', counterparty: $this->carrier, amountClaimed: '200', direction: ClaimDirection::Receivable,
            ));
            app(TransitionCase::class)($this->finance, $receivable, CaseStatus::Submitted);
            app(RecordRecovery::class)($this->finance, $receivable, '200', CarbonImmutable::parse('2026-09-17', 'UTC'));
        });

        $this->sync();
        $demurrage = $this->costs()->firstWhere('category', CostCategory::Demurrage);
        $recovery = $this->costs()->firstWhere('category', CostCategory::ClaimRecovery);
        $this->assertSame(['1350.0000', CostStatus::Confirmed, CostSource::Claim], [$demurrage?->amount, $demurrage?->status, $demurrage?->source]);
        $this->assertSame('200.0000', $recovery?->amount);
        $this->assertTrue($recovery?->category->isCredit());
        $this->assertSame('-200.0000', $recovery?->signedAmount()->toStorage());

        // A manual cost in another currency: converted with the rate of its day.
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $rate = new CurrencyRate;
            $rate->forceFill(['base_currency' => 'USD', 'quote_currency' => 'TRY', 'rate' => '41.5', 'rate_date' => '2026-09-16', 'source' => 'TCMB'])->save();
        });
        $this->actingAs($this->finance)->from("/operations/{$this->operation->ulid}/costs")->post("/operations/{$this->operation->ulid}/costs", [
            'category' => 'port_charges', 'status' => 'confirmed', 'description' => 'Port dues Iskenderun', 'amount' => '41500', 'currency' => 'TRY', 'incurred_on' => '2026-09-16',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->finance)->post("/operations/{$this->operation->ulid}/costs", [
            'category' => 'agency', 'status' => 'confirmed', 'description' => 'Agency fee', 'amount' => '500', 'currency' => 'EUR', 'incurred_on' => '2026-09-16',
        ])->assertSessionHasNoErrors();

        // 41,500 TRY at 41.5 = 1,000 USD; demurrage 1,350 − recovery 200 = 2,150 USD; the euro line has no rate.
        $this->actingAs($this->finance)->get("/operations/{$this->operation->ulid}/costs")->assertOk()
            ->assertSee('$2,150.00', false)
            ->assertSee(__('finance.unconverted', ['count' => 1]))
            ->assertSee(__('finance.no_rate'))
            ->assertSee('data-cost-source="claim"', false);

        $manual = $this->costs()->firstWhere('category', CostCategory::PortCharges);
        $this->actingAs($this->finance)->from("/operations/{$this->operation->ulid}/costs")->delete("/costs/{$manual?->ulid}")->assertSessionHasNoErrors();
        $this->actingAs($this->finance)->from("/operations/{$this->operation->ulid}/costs")->delete("/costs/{$demurrage?->ulid}")->assertSessionHasErrors(['cost' => __('finance.errors.derived_cost')]);

        // When the claim is written off the derived cost disappears on the next run.
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $case = CaseFile::query()->where('title', 'Owners demurrage')->sole();
            app(TransitionCase::class)($this->finance, $case, CaseStatus::WrittenOff, 'Owners withdrew the claim');
        });
        $counts = $this->sync();
        $this->assertSame(1, $counts['removed']);
        $this->assertNull($this->costs()->firstWhere('category', CostCategory::Demurrage));
    }

    #[Test]
    public function costs_and_tariffs_follow_permissions_and_tenants(): void
    {
        $this->tariff()->assertSessionHasNoErrors();
        $rate = $this->tenant()->runForCompany($this->atlas, fn () => CarrierRate::query()->sole());

        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->actingAs($operations)->get("/operations/{$this->operation->ulid}/costs")->assertForbidden();
        $this->tariff([], $operations)->assertForbidden();

        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $this->actingAs($executive)->get("/operations/{$this->operation->ulid}/costs")->assertOk()->assertDontSee('data-sync-costs', false);
        $this->actingAs($executive)->post("/operations/{$this->operation->ulid}/costs/sync")->assertForbidden();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get("/operations/{$this->operation->ulid}/costs")->assertNotFound();
        $this->actingAs($intruder)->get('/logistics/carrier-rates')->assertOk()->assertSee('data-empty', false);
        $this->actingAs($intruder)->delete("/logistics/carrier-rates/{$rate->ulid}")->assertNotFound();
    }
}
