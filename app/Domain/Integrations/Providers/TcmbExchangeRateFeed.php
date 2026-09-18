<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Providers;

use App\Domain\Integrations\Contracts\ExchangeRateFeed;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Domain\Money\ValueObjects\ExchangeRate;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory as Http;
use SimpleXMLElement;
use Throwable;

/**
 * The Turkish central bank's daily bulletin (`.../kurlar/YYYYMM/DDMMYYYY.xml`), which quotes foreign currencies
 * against the lira. We publish each as base → TRY using the **selling** rate ("ForexSelling"), the figure a
 * company actually pays to buy currency, and say so in the rate's source.
 *
 * On a day the bank published nothing — a weekend or a holiday — the bulletin is simply absent. That is not a
 * failure: it returns no rates, and the caller records that nothing was published.
 */
final readonly class TcmbExchangeRateFeed implements ExchangeRateFeed
{
    /** Currencies quoted per unit differ: the bulletin says how many units a rate is for. */
    public function __construct(
        private Http $http,
        private string $baseUrl = 'https://www.tcmb.gov.tr',
        private int $timeout = 20,
        private int $attempts = 2,
    ) {}

    public function ratesFor(CarbonImmutable $date): array
    {
        $url = $this->baseUrl.'/kurlar/'.$date->format('Ym').'/'.$date->format('dmY').'.xml';

        try {
            $response = $this->http->timeout($this->timeout)->retry($this->attempts, 500, throw: false)->get($url);
        } catch (Throwable $e) {
            throw IntegrationUnavailable::transport($e->getMessage());
        }

        if ($response->status() === 404) {
            return []; // nothing published that day
        }
        if ($response->failed()) {
            throw IntegrationUnavailable::transport('HTTP '.$response->status());
        }

        try {
            $xml = new SimpleXMLElement($response->body());
        } catch (Throwable) {
            throw IntegrationUnavailable::unreadable($url);
        }

        $rates = [];
        foreach ($xml->Currency as $currency) {
            $code = strtoupper(trim((string) $currency['CurrencyCode']));
            $selling = trim((string) $currency->ForexSelling);
            $unit = (int) trim((string) $currency->Unit);
            if ($code === '' || $code === 'TRY' || $selling === '' || $unit < 1 || ! is_numeric($selling)) {
                continue;
            }

            try {
                // Quoted per `Unit` units (JPY is per 100), so one unit is the published figure divided by it.
                $rates[] = new ExchangeRate($code, 'TRY', bcdiv($selling, (string) $unit, 10), $this->name(), $date);
            } catch (Throwable) {
                continue; // a currency this system does not know
            }
        }

        return $rates;
    }

    public function name(): string
    {
        return 'TCMB';
    }

    public function isConfigured(): bool
    {
        return true; // a public bulletin: no key to hold
    }
}
