<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Providers;

use App\Domain\Integrations\Contracts\ExchangeRateFeed;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use Carbon\CarbonImmutable;

/**
 * The default: no feed. Rates are then entered by hand, which is how the product worked before any integration
 * existed and must keep working.
 */
final class NullExchangeRateFeed implements ExchangeRateFeed
{
    public function ratesFor(CarbonImmutable $date): array
    {
        throw IntegrationUnavailable::notConfigured($this->name());
    }

    public function name(): string
    {
        return 'none';
    }

    public function isConfigured(): bool
    {
        return false;
    }
}
