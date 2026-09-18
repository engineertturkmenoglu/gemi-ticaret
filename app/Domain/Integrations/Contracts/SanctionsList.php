<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Contracts;

use App\Domain\Integrations\DTOs\SanctionsMatch;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;

/**
 * A list to screen names and vessel identifiers against. The list says what it matched and which version of
 * itself said so; it never decides what the company should do about it.
 */
interface SanctionsList
{
    /**
     * @param  list<string>  $identifiers  IMO or registration numbers to match exactly
     * @return list<SanctionsMatch>
     *
     * @throws IntegrationUnavailable
     */
    public function screen(string $name, array $identifiers = []): array;

    public function name(): string;

    /** What version of the list answered, recorded with every screening. */
    public function version(): string;

    public function isConfigured(): bool;
}
