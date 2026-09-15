<?php

declare(strict_types=1);

namespace App\Domain\Counterparty\Actions;

use App\Models\Counterparty;

/**
 * Counterparties are archived, never deleted: operations, contracts and claims keep referring to them.
 */
final class SetCounterpartyArchived
{
    public function __invoke(Counterparty $counterparty, bool $archived): void
    {
        $counterparty->archived_at = $archived ? ($counterparty->archived_at ?? now()) : null;
        $counterparty->save();
    }
}
