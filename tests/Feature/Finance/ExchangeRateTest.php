<?php

declare(strict_types=1);

namespace Tests\Feature\Finance;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Money\Exceptions\MissingExchangeRate;
use App\Domain\Money\Services\ExchangeRateRepository;
use App\Domain\Money\Services\MoneyConverter;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Money\ValueObjects\Money;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ExchangeRateTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 12:00:00', 'UTC'));
        $this->atlas = Company::factory()->create(['reporting_currency' => 'USD']);
        $this->finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /**
     * @param  array<string, string>  $overrides
     */
    private function store(array $overrides = [], ?User $actor = null): TestResponse
    {
        return $this->actingAs($actor ?? $this->finance)->from('/settings/exchange-rates')->post('/settings/exchange-rates', array_merge([
            'base_currency' => 'usd', 'quote_currency' => 'try', 'rate' => '41.2500', 'rate_date' => '2026-09-17', 'source' => 'TCMB',
        ], $overrides));
    }

    private function rate(string $base, string $quote, string $on, ?string $source = null): ?ExchangeRate
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => app(ExchangeRateRepository::class)->find($base, $quote, CarbonImmutable::parse($on, 'UTC'), $source));
    }

    #[Test]
    public function rates_are_entered_with_source_and_date_and_replace_the_same_quote(): void
    {
        $this->store()->assertSessionHasNoErrors()->assertRedirect('/settings/exchange-rates');
        $this->store(['rate' => '41.5000'])->assertSessionHasNoErrors();

        $rate = $this->tenant()->runForCompany($this->atlas, fn () => CurrencyRate::query()->sole());
        $this->assertSame(['USD', 'TRY', '41.5000000000', 'TCMB'], [$rate->base_currency, $rate->quote_currency, $rate->rate, $rate->source]);
        $this->assertSame($this->atlas->id, $rate->company_id);

        $this->store(['rate' => '0'])->assertSessionHasErrors('rate');
        $this->store(['quote_currency' => 'usd'])->assertSessionHasErrors(['rate' => __('finance.errors.rate')]);
        $this->store(['quote_currency' => 'zzz'])->assertSessionHasErrors();
        $this->store(['rate_date' => '2026-09-30'])->assertSessionHasErrors(['rate_date' => __('finance.errors.future_date')]);
        $this->store(['source' => ' '])->assertSessionHasErrors('source');

        $this->actingAs($this->finance)->get('/settings/exchange-rates')->assertOk()->assertSee('data-rate="USD/TRY"', false)->assertSee('41.5');
        $this->actingAs($this->finance)->get('/settings/exchange-rates?pair=EUR')->assertOk()->assertSee('data-empty', false);
    }

    #[Test]
    public function lookup_prefers_the_exact_date_a_company_rate_and_falls_back_within_the_window(): void
    {
        $this->store(['rate' => '41.0000', 'rate_date' => '2026-09-10']);
        $this->store(['rate' => '41.5000', 'rate_date' => '2026-09-15']);

        $this->assertSame('41.5000000000', $this->rate('USD', 'TRY', '2026-09-15')?->rate->toString());
        // No rate on the 17th: the latest within the seven-day window is used, and it says which date it is from.
        $this->assertSame(['41.5000000000', '2026-09-15'], [$this->rate('USD', 'TRY', '2026-09-17')?->rate->toString(), $this->rate('USD', 'TRY', '2026-09-17')?->date->toDateString()]);
        $this->assertSame('41.0000000000', $this->rate('USD', 'TRY', '2026-09-14')?->rate->toString());
        $this->assertNull($this->rate('USD', 'TRY', '2026-09-30'), 'Older than the fallback window.');
        $this->assertNull($this->rate('USD', 'TRY', '2026-09-09'));

        // The inverse pair is derived when only one direction is stored.
        $inverse = $this->rate('TRY', 'USD', '2026-09-15');
        $this->assertSame(['TRY', 'USD', '0.0240963855'], [$inverse?->base, $inverse?->quote, $inverse?->rate->toString()]);

        // A platform rate is available to every company, but the company's own rate of the same date wins.
        $this->tenant()->runAsSystem(function (): void {
            $platform = new CurrencyRate;
            $platform->forceFill(['company_id' => null, 'base_currency' => 'EUR', 'quote_currency' => 'USD', 'rate' => '1.1000000000', 'rate_date' => '2026-09-15', 'source' => 'ECB'])->save();
            $platform = new CurrencyRate;
            $platform->forceFill(['company_id' => null, 'base_currency' => 'USD', 'quote_currency' => 'TRY', 'rate' => '40.0000000000', 'rate_date' => '2026-09-15', 'source' => 'ECB'])->save();
        });
        $this->assertSame('1.1000000000', $this->rate('EUR', 'USD', '2026-09-15')?->rate->toString());
        $this->assertSame('41.5000000000', $this->rate('USD', 'TRY', '2026-09-15', 'TCMB')?->rate->toString());

        $rival = Company::factory()->create();
        $this->assertNull($this->tenant()->runForCompany($rival, fn () => app(ExchangeRateRepository::class)->find('USD', 'TRY', CarbonImmutable::parse('2026-09-15', 'UTC'), 'TCMB')));
        $this->assertSame('40.0000000000', $this->tenant()->runForCompany($rival, fn () => app(ExchangeRateRepository::class)->find('USD', 'TRY', CarbonImmutable::parse('2026-09-15', 'UTC'))?->rate->toString()));
    }

    #[Test]
    public function conversion_uses_a_stored_rate_or_refuses(): void
    {
        $this->store(['rate' => '41.5000', 'rate_date' => '2026-09-15']);

        $converted = $this->tenant()->runForCompany($this->atlas, fn () => app(MoneyConverter::class)->convert(Money::of('1250.00', 'USD'), 'TRY', CarbonImmutable::parse('2026-09-16', 'UTC')));
        $this->assertSame('51875.0000', $converted->converted->toStorage());
        $this->assertSame('TCMB', $converted->rate?->source);
        $this->assertSame('2026-09-15', $converted->rate?->date->toDateString());

        $same = $this->tenant()->runForCompany($this->atlas, fn () => app(MoneyConverter::class)->convert(Money::of('10', 'USD'), 'USD', CarbonImmutable::parse('2026-09-16', 'UTC')));
        $this->assertNull($same->rate);

        $this->assertNull($this->tenant()->runForCompany($this->atlas, fn () => app(MoneyConverter::class)->tryConvert(Money::of('10', 'USD'), 'JPY', CarbonImmutable::parse('2026-09-16', 'UTC'))));
        $this->expectException(MissingExchangeRate::class);
        $this->tenant()->runForCompany($this->atlas, fn () => app(MoneyConverter::class)->convert(Money::of('10', 'USD'), 'JPY', CarbonImmutable::parse('2026-09-16', 'UTC')));
    }

    #[Test]
    public function managing_rates_needs_the_permission_and_stays_inside_the_tenant(): void
    {
        $this->store()->assertSessionHasNoErrors();
        $rate = $this->tenant()->runForCompany($this->atlas, fn () => CurrencyRate::query()->whereNotNull('company_id')->sole());

        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $this->actingAs($executive)->get('/settings/exchange-rates')->assertOk()->assertDontSee('data-delete-rate', false);
        $this->store([], $executive)->assertForbidden();
        $this->actingAs($executive)->delete("/settings/exchange-rates/{$rate->ulid}")->assertForbidden();

        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->actingAs($operations)->get('/settings/exchange-rates')->assertForbidden();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get('/settings/exchange-rates')->assertOk()->assertDontSee('data-rate="USD/TRY"', false);
        $this->actingAs($intruder)->delete("/settings/exchange-rates/{$rate->ulid}")->assertNotFound();

        $this->actingAs($this->finance)->delete("/settings/exchange-rates/{$rate->ulid}")->assertRedirect();
        $this->assertSame(0, $this->tenant()->runForCompany($this->atlas, fn () => CurrencyRate::query()->whereNotNull('company_id')->count()));

        // Platform rates belong to everyone: a tenant cannot delete them.
        $platform = $this->tenant()->runAsSystem(function (): CurrencyRate {
            $rate = new CurrencyRate;
            $rate->forceFill(['company_id' => null, 'base_currency' => 'EUR', 'quote_currency' => 'USD', 'rate' => '1.1', 'rate_date' => '2026-09-15', 'source' => 'ECB'])->save();

            return $rate;
        });
        $this->actingAs($this->finance)->from('/settings/exchange-rates')->delete("/settings/exchange-rates/{$platform->ulid}")->assertForbidden();
    }
}
