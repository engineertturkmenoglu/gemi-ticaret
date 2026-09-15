<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Exceptions;

use RuntimeException;

/**
 * The strategy exists but the operation lacks the figures to compare (e.g. no BL and no delivered trip).
 */
final class ReconciliationNotPossible extends RuntimeException
{
    /**
     * @param  list<string>  $missing  translation keys under reconciliation.missing.*
     */
    public function __construct(public readonly array $missing)
    {
        parent::__construct('Reconciliation not possible: '.implode(', ', $missing));
    }
}
