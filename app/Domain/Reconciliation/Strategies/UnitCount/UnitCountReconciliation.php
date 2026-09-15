<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\UnitCount;

use App\Domain\Reconciliation\Contracts\ReconciliationStrategyInterface;
use App\Domain\Reconciliation\Contracts\ReconciliationSubject;
use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use App\Domain\Reconciliation\ValueObjects\ReconciliationResult;
use App\Models\Operation;
use InvalidArgumentException;

/**
 * Counted cargo (bagged, breakbulk): piece counts with damaged units, weight as a secondary check.
 */
final readonly class UnitCountReconciliation implements ReconciliationStrategyInterface
{
    public function __construct(
        private UnitCountInputsLoader $loader,
        private UnitCountCalculator $calculator,
    ) {}

    public function key(): ReconciliationStrategyKey
    {
        return ReconciliationStrategyKey::UnitCount;
    }

    public function version(): string
    {
        return UnitCountCalculator::VERSION;
    }

    public function reconcile(ReconciliationSubject $subject): ReconciliationResult
    {
        if (! $subject instanceof Operation) {
            throw new InvalidArgumentException('Unit count reconciliation runs on operations.');
        }

        return $this->calculator->calculate($this->loader->load($subject));
    }
}
