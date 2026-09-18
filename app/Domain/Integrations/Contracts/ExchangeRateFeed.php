<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Domain\Money\ValueObjects\ExchangeRate;
use Carbon\CarbonImmutable;

/**
 * A source of published exchange rates. A feed reports what it published for a date and nothing else: it never
 * decides which rates this system uses, and it never invents a rate for a day the source did not publish.
 */
interface ExchangeRateFeed
{
    /**
     * @return list<ExchangeRate> empty when the source published nothing for that date (a weekend, a holiday)
     *
     * @throws IntegrationUnavailable
     */
    public function ratesFor(CarbonImmutable $date): array;

    /** Short name recorded as the rate's source, e.g. "TCMB". */
    public function name(): string;

    public function isConfigured(): bool;
}
