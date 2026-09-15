<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\BulkWeight;

use App\Domain\Reconciliation\Contracts\ReconciliationStrategyInterface;
use App\Domain\Reconciliation\Contracts\ReconciliationSubject;
use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use App\Domain\Reconciliation\ValueObjects\ReconciliationResult;
use App\Models\Operation;
use InvalidArgumentException;

/**
 * Weight-measured dry cargo (coal, ore, grain, steel…): loads the operation's evidence and hands it
 * to the pure BulkWeightCalculator.
 */
final readonly class BulkWeightReconciliation implements ReconciliationStrategyInterface
{
    public function __construct(
        private BulkWeightInputsLoader $loader,
        private BulkWeightCalculator $calculator,
    ) {}

    public function key(): ReconciliationStrategyKey
    {
        return ReconciliationStrategyKey::BulkWeight;
    }

    public function version(): string
    {
        return BulkWeightCalculator::VERSION;
    }

    public function reconcile(ReconciliationSubject $subject): ReconciliationResult
    {
        if (! $subject instanceof Operation) {
            throw new InvalidArgumentException('Bulk weight reconciliation runs on operations.');
        }

        return $this->calculator->calculate($this->loader->load($subject));
    }
}
