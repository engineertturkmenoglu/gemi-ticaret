<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Contracts;

use App\Domain\Cargo\Enums\CargoType;
use App\Domain\Cargo\Enums\PrimaryMeasure;

/**
 * Anything that can be reconciled (an operation, a single transport leg). Implemented by the
 * Operation model in slice 1.5 and by TransportLeg in Phase 3; strategies depend only on this.
 */
interface ReconciliationSubject
{
    public function reconciliationCargoType(): CargoType;

    public function reconciliationPrimaryMeasure(): PrimaryMeasure;
}
