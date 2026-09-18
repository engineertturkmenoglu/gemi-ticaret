<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Providers;

use App\Domain\Integrations\Contracts\SanctionsList;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;

/**
 * The default: no list. Screening is then whatever the compliance team already does outside this system, and
 * the product says so rather than implying a clean result.
 */
final class NullSanctionsList implements SanctionsList
{
    public function screen(string $name, array $identifiers = []): array
    {
        throw IntegrationUnavailable::notConfigured($this->name());
    }

    public function name(): string
    {
        return 'none';
    }

    public function version(): string
    {
        return '—';
    }

    public function isConfigured(): bool
    {
        return false;
    }
}
