<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Exceptions;

use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use RuntimeException;

final class ReconciliationNotAvailable extends RuntimeException
{
    public function __construct(public readonly ReconciliationStrategyKey $strategy)
    {
        parent::__construct("No reconciliation strategy is installed for [{$strategy->value}] yet.");
    }
}
