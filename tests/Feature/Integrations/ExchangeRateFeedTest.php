<?php

declare(strict_types=1);

namespace Tests\Feature\Integrations;

use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Integrations\Actions\SyncExchangeRates;
use App\Domain\Integrations\Contracts\ExchangeRateFeed;
use App\Domain\Integrations\Enums\IntegrationOutcome;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Domain\Integrations\Providers\NullExchangeRateFeed;
use App\Domain\Integrations\Providers\TcmbExchangeRateFeed;
use App\Domain\Money\Services\ExchangeRateRepository;
use App\Models\Company;
use App\Models\CurrencyRate;
use App\Models\IntegrationCall;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Published rates are pulled into the platform table with the source and date they were published under, a
 * company's own rate still wins, and a day nobody published is recorded as such rather than as a failure.
 */
final class ExchangeRateFeedTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $admin;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 09:00:00', 'UTC'));
        $this->atlas = Company::factory()->create(['reporting_currency' => 'USD']);
        $this->admin = $this->memberWithRole($this->atlas, SystemRole::Administrator);
        $this->owner = $this->memberWithRole($this->atlas, SystemRole::Owner);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function bulletin(): string
    {
        return <<<'XML'
            <?xml version="1.0" encoding="UTF-8"?>
            <Tarih_Date Tarih="17.09.2026">
                <Currency CurrencyCode="USD"><Unit>1</Unit><ForexBuying>41.5500</ForexBuying><ForexSelling>41.6400</ForexSelling></Currency>
                <Currency CurrencyCode="EUR"><Unit>1</Unit><ForexBuying>45.1000</ForexBuying><ForexSelling>45.2200</ForexSelling></Currency>
                <Currency CurrencyCode="JPY"><Unit>100</Unit><ForexBuying>27.8000</ForexBuying><ForexSelling>27.9500</ForexSelling></Currency>
                <Currency CurrencyCode="XDR"><Unit>1</Unit><ForexBuying></ForexBuying><ForexSelling></ForexSelling></Currency>
            </Tarih_Date>
            XML;
    }

    private function feed(Http $http): TcmbExchangeRateFeed
    {
        return new TcmbExchangeRateFeed($http, 'https://tcmb.test', 5, 1);
    }

    private function useFeed(ExchangeRateFeed $feed): void
    {
        $this->app->instance(ExchangeRateFeed::class, $feed);
    }

    private function rates(): array
    {
        return $this->tenant()->runAsSystem(fn () => CurrencyRate::query()->whereNull('company_id')
            ->orderBy('quote_currency')->orderBy('base_currency')->get()
            ->mapWithKeys(fn (CurrencyRate $rate) => [$rate->base_currency.'/'.$rate->quote_currency => $rate->rate])->all());
    }

    #[Test]
    public function the_bulletin_is_read_per_unit_and_stored_as_platform_rates(): void
    {
        $http = new Http;
        $http->fake(['*' => $http->response($this->bulletin())]);
        $this->useFeed($this->feed($http));

        $result = $this->app->make(SyncExchangeRates::class)(CarbonImmutable::parse('2026-09-17', 'UTC'));

        // JPY is quoted per 100 units, so one yen is 27.95 / 100. An empty quote is skipped, not stored as zero.
        $this->assertSame(['written' => 3, 'outcome' => IntegrationOutcome::Succeeded], $result);
        $this->assertSame([
            'EUR/TRY' => '45.2200000000',
            'JPY/TRY' => '0.2795000000',
            'USD/TRY' => '41.6400000000',
        ], $this->rates());

        $stored = $this->tenant()->runAsSystem(fn () => CurrencyRate::query()->where('base_currency', 'USD')->sole());
        $this->assertSame(['TCMB', '2026-09-17', null], [$stored->source, $stored->rate_date->toDateString(), $stored->company_id]);

        $http->assertSent(fn (Request $request): bool => $request->url() === 'https://tcmb.test/kurlar/202609/17092026.xml');

        $call = $this->tenant()->runAsSystem(fn () => IntegrationCall::query()->sole());
        $this->assertSame([IntegrationOutcome::Succeeded, 'TCMB', 'exchange_rates', 3, null], [
            $call->outcome, $call->provider, $call->integration, $call->items, $call->company_id,
        ]);
    }

    #[Test]
    public function running_it_twice_updates_the_same_rates_and_a_company_rate_still_wins(): void
    {
        $http = new Http;
        $http->fake(['*' => $http->response($this->bulletin())]);
        $this->useFeed($this->feed($http));
        $date = CarbonImmutable::parse('2026-09-17', 'UTC');

        $this->app->make(SyncExchangeRates::class)($date);

        // A corrected bulletin replaces the figure instead of adding a second opinion.
        $corrected = new Http;
        $corrected->fake(['*' => $corrected->response(str_replace('41.6400', '41.7000', $this->bulletin()))]);
        $this->useFeed($this->feed($corrected));
        $this->app->make(SyncExchangeRates::class)($date);

        $this->assertSame('41.7000000000', $this->rates()['USD/TRY']);
        $this->assertSame(3, $this->tenant()->runAsSystem(fn () => CurrencyRate::query()->whereNull('company_id')->count()));

        // The company's own rate of the same day and source is what its figures use.
        $this->actingAs($this->admin)->from('/settings/exchange-rates')->post('/settings/exchange-rates', [
            'base_currency' => 'USD', 'quote_currency' => 'TRY', 'rate' => '42.0000', 'rate_date' => '2026-09-17', 'source' => 'TCMB',
        ])->assertSessionHasNoErrors();

        $found = $this->tenant()->runForCompany($this->atlas, fn () => app(ExchangeRateRepository::class)->find('USD', 'TRY', $date));
        $this->assertSame('42.0000000000', $found?->rate->toString());
    }

    #[Test]
    public function a_day_with_no_bulletin_is_recorded_as_such_and_a_failure_is_recorded_too(): void
    {
        $http = new Http;
        $http->fake(['*' => $http->response('Not found', 404)]);
        $this->useFeed($this->feed($http));

        $result = $this->app->make(SyncExchangeRates::class)(CarbonImmutable::parse('2026-09-20', 'UTC'));
        $this->assertSame(['written' => 0, 'outcome' => IntegrationOutcome::Empty], $result, 'A weekend is not a failure.');
        $this->assertSame([], $this->rates());

        $broken = new Http;
        $broken->fake(['*' => $broken->response('server exploded', 503)]);
        $this->useFeed($this->feed($broken));
        try {
            $this->app->make(SyncExchangeRates::class)(CarbonImmutable::parse('2026-09-18', 'UTC'));
            $this->fail('A failing provider must reach the caller.');
        } catch (IntegrationUnavailable $failure) {
            $this->assertSame('integrations.errors.transport', $failure->reasonKey);
        }

        $outcomes = $this->tenant()->runAsSystem(fn () => IntegrationCall::query()->orderBy('id')->pluck('outcome')->all());
        $this->assertSame([IntegrationOutcome::Empty, IntegrationOutcome::Failed], $outcomes);
    }

    #[Test]
    public function with_no_feed_configured_nothing_is_called_and_the_screen_says_so(): void
    {
        $this->useFeed(new NullExchangeRateFeed);

        try {
            $this->app->make(SyncExchangeRates::class)(CarbonImmutable::parse('2026-09-17', 'UTC'));
            $this->fail('An unconfigured feed must not pretend to work.');
        } catch (IntegrationUnavailable $failure) {
            $this->assertSame('integrations.errors.not_configured', $failure->reasonKey);
        }
        $this->assertSame(IntegrationOutcome::Skipped, $this->tenant()->runAsSystem(fn () => IntegrationCall::query()->sole()->outcome));

        $this->actingAs($this->admin)->get('/settings/exchange-rates')->assertOk()
            ->assertSee('data-feed-off', false)
            ->assertSee(__('integrations.rates.off'))
            ->assertDontSee('data-sync-rates', false);
    }

    #[Test]
    public function fetching_now_needs_the_integrations_right_and_reports_what_it_stored(): void
    {
        $http = new Http;
        $http->fake(['*' => $http->response($this->bulletin())]);
        $this->useFeed($this->feed($http));

        $finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);
        $this->actingAs($finance)->get('/settings/exchange-rates')->assertOk()->assertDontSee('data-sync-rates', false);
        $this->actingAs($finance)->post('/settings/exchange-rates/sync', ['date' => '2026-09-17'])->assertForbidden();

        // Managing integrations is deliberately outside the administrator role: it reaches beyond this company.
        $this->actingAs($this->admin)->post('/settings/exchange-rates/sync', ['date' => '2026-09-17'])->assertForbidden();

        $this->actingAs($this->owner)->from('/settings/exchange-rates')
            ->post('/settings/exchange-rates/sync', ['date' => '2026-09-17'])
            ->assertSessionHas('status', __('integrations.rates.synced', ['count' => 3, 'date' => '2026-09-17']));

        $this->actingAs($this->owner)->get('/settings/exchange-rates')->assertOk()
            ->assertSee('data-feed="TCMB"', false)
            ->assertSee('data-feed-call="succeeded"', false)
            ->assertSee(__('integrations.rates.items', ['count' => 3]))
            ->assertSee('41.64');

        $call = $this->tenant()->runAsSystem(fn () => IntegrationCall::query()->latest('id')->first());
        $this->assertSame($this->owner->id, $call?->user_id, 'A manual fetch records who asked for it.');
    }
}
