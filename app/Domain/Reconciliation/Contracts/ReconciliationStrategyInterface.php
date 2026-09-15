<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Contracts;

use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use App\Domain\Reconciliation\ValueObjects\ReconciliationResult;

/**
 * Deterministic reconciliation mathematics for one family of cargo (SPEC §3.3):
 * BulkWeight and UnitCount are implemented in Phase 4; LiquidVolume is a Phase 2 stub;
 * Container and Piece follow demand. Implementations are pure: no persistence, no AI.
 */
interface ReconciliationStrategyInterface
{
    public function key(): ReconciliationStrategyKey;

    public function version(): string;

    public function reconcile(ReconciliationSubject $subject): ReconciliationResult;
}
