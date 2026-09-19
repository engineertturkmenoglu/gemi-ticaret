<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Cases\Actions\OpenCase;
use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Finance\Actions\SaveCost;
use App\Domain\Finance\DTOs\CostData;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\CostStatus;
use App\Domain\Finance\Exceptions\InvalidFinanceRecord;
use App\Domain\Finance\Services\OperationPnl;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Money\Services\TransactionRate;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reporting\Enums\ReportingPeriod;
use App\Domain\Reporting\Services\CompanyPulseReport;
use App\Models\CaseFile;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Cost;
use App\Models\CurrencyRate;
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
 * The rate belongs to the transaction. A person types the rate the money was actually converted at —
 * the bank's, the customs rate, the one agreed — and that is the rate the result is built on. When
 * nobody types one, the rate stored for that day is used and recorded as such, so every converted
 * figure can say where its rate came from.
 */
final class BookedExchangeRateTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $finance;

    private Operation $operation;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create(['reporting_currency' => 'USD']);
        $this->finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);

        $this->tenant()->runForCompany($this->atlas, function (): void {
            $operation = new Operation([
                'commodity_id' => Commodity::query()->withoutGlobalScopes()->where('name', 'Steam coal')->sole()->id,
                'load_port_id' => Port::query()->withoutGlobalScopes()->where('unlocode', 'ITTAR')->sole()->id,
                'discharge_port_id' => Port::query()->withoutGlobalScopes()->where('unlocode', 'TRISK')->sole()->id,
            ]);
            $operation->forceFill(['reference' => 'OP-FX-1', 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();
            $this->operation = $operation;

            // The table says 1 EUR = 1.10 USD that day. The bank gave us 1.05.
            $rate = new CurrencyRate;
            $rate->forceFill([
                'company_id' => $this->atlas->id,
                'base_currency' => 'EUR', 'quote_currency' => 'USD', 'rate' => '1.1000000000',
                'rate_date' => '2026-09-15', 'source' => 'TCMB',
            ])->save();
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function cost(?string $rate, string $amount = '1000'): Cost
    {
        return $this->tenant()->runForCompany($this->atlas, fn (): Cost => app(SaveCost::class)(
            $this->finance,
            $this->operation,
            new CostData(
                category: CostCategory::PortCharges,
                status: CostStatus::Confirmed,
                description: 'Port dues at Iskenderun',
                amount: $amount,
                currency: 'EUR',
                incurredOn: CarbonImmutable::parse('2026-09-15', 'UTC'),
                exchangeRate: $rate,
            ),
        ));
    }

    #[Test]
    public function a_rate_typed_at_the_transaction_is_the_rate_the_result_is_built_on(): void
    {
        $cost = $this->cost('1.05');

        $this->assertSame('1.0500000000', $cost->exchange_rate);
        $this->assertSame('USD', $cost->exchange_rate_to);
        $this->assertSame(TransactionRate::MANUAL, $cost->exchange_rate_source);

        $pnl = $this->tenant()->runForCompany($this->atlas,
            fn () => app(OperationPnl::class)->for($this->operation->fresh(), 'USD', CarbonImmutable::parse('2026-09-15', 'UTC')));

        $line = $pnl->lines[0];
        $this->assertSame('1050.0000', $line->historical?->converted->toStorage(), '1,000 € at the rate we booked, not at 1.10.');
        $this->assertSame('1050.0000', $pnl->cost->toStorage());
    }

    #[Test]
    public function leaving_it_empty_books_the_stored_rate_and_says_so(): void
    {
        $cost = $this->cost(null);

        $this->assertSame('1.1000000000', $cost->exchange_rate, 'The rate the table held that day.');
        $this->assertSame('TCMB', $cost->exchange_rate_source, 'And where that rate came from, kept with it.');

        $pnl = $this->tenant()->runForCompany($this->atlas,
            fn () => app(OperationPnl::class)->for($this->operation->fresh(), 'USD', CarbonImmutable::parse('2026-09-15', 'UTC')));
        $this->assertSame('1100.0000', $pnl->cost->toStorage());
    }

    #[Test]
    public function a_rate_that_is_not_a_positive_number_is_refused(): void
    {
        foreach (['0', '-2', 'yesterday'] as $bad) {
            try {
                $this->cost($bad);
                $this->fail('A rate of "'.$bad.'" was accepted.');
            } catch (InvalidFinanceRecord $e) {
                $this->assertSame('exchange_rate', $e->field);
            }
        }
    }

    #[Test]
    public function a_booking_is_only_used_for_the_pair_it_was_made_for(): void
    {
        // Booked EUR → USD. Read in TRY, that rate says nothing, so the stored table is asked instead —
        // and it has no EUR/TRY rate, so the line is reported as unconverted rather than invented.
        $this->cost('1.05');

        $pnl = $this->tenant()->runForCompany($this->atlas,
            fn () => app(OperationPnl::class)->for($this->operation->fresh(), 'TRY', CarbonImmutable::parse('2026-09-15', 'UTC')));

        $this->assertCount(1, $pnl->unconverted);
        $this->assertSame('0.0000', $pnl->cost->toStorage());
    }

    #[Test]
    public function the_form_takes_the_rate_and_the_screen_states_what_it_was_booked_at(): void
    {
        $this->actingAs($this->finance)->post("/operations/{$this->operation->ulid}/costs", [
            'category' => CostCategory::Stevedoring->value,
            'status' => CostStatus::Confirmed->value,
            'description' => 'Stevedoring, hold 2',
            'amount' => '2000',
            'currency' => 'EUR',
            'incurred_on' => '2026-09-15',
            'exchange_rate' => '1.0750',
        ])->assertSessionHasNoErrors();

        $this->actingAs($this->finance)->get("/operations/{$this->operation->ulid}/costs")->assertOk()
            ->assertSee('data-booked-rate="manual"', false)
            ->assertSee('1.075');

        // And a rate that is not a number never reaches the action.
        $this->actingAs($this->finance)->post("/operations/{$this->operation->ulid}/costs", [
            'category' => CostCategory::Stevedoring->value,
            'status' => CostStatus::Confirmed->value,
            'description' => 'Stevedoring, hold 3',
            'amount' => '2000',
            'currency' => 'EUR',
            'incurred_on' => '2026-09-15',
            'exchange_rate' => 'about one',
        ])->assertSessionHasErrors('exchange_rate');
    }

    #[Test]
    public function editing_a_record_does_not_quietly_re_value_it(): void
    {
        $cost = $this->cost('1.05');

        // The same cost, edited without touching the rate field: the rate it was booked at survives.
        $again = $this->tenant()->runForCompany($this->atlas, fn (): Cost => app(SaveCost::class)(
            $this->finance,
            $this->operation,
            new CostData(
                category: CostCategory::PortCharges,
                status: CostStatus::Confirmed,
                description: 'Port dues at Iskenderun, corrected',
                amount: '1200',
                currency: 'EUR',
                incurredOn: CarbonImmutable::parse('2026-09-15', 'UTC'),
            ),
            $cost,
        ));

        $this->assertSame('1.0500000000', $again->exchange_rate, 'Not silently replaced by the stored 1.10.');
        $this->assertSame(TransactionRate::MANUAL, $again->exchange_rate_source);
    }

    #[Test]
    public function a_claim_is_rolled_up_at_the_rate_it_was_booked_at(): void
    {
        $case = $this->tenant()->runForCompany($this->atlas, fn (): CaseFile => app(OpenCase::class)(
            $this->finance,
            $this->operation,
            new CaseData(
                type: CaseType::SupplierShortLoad,
                title: 'Shortage against the supplier',
                currency: 'EUR',
                amountClaimed: '4000',
                exchangeRate: '1.0800',
            ),
        ));

        $this->assertSame('1.0800000000', $case->exchange_rate);
        $this->assertSame('USD', $case->exchange_rate_to);
        $this->assertSame(TransactionRate::MANUAL, $case->exchange_rate_source);

        // And the claim is rolled up at its own rate: 4,000 € × 1.08, not × 1.10.
        $record = $this->tenant()->runForCompany($this->atlas,
            fn () => app(CompanyPulseReport::class)->for(ReportingPeriod::Month, true));
        $this->assertSame('4320.0000', $record->claimed->toStorage());
    }
}
