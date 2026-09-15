<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Services;

use App\Domain\Reconciliation\Contracts\ReconciliationStrategyInterface;
use App\Domain\Reconciliation\Contracts\ReconciliationSubject;
use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotAvailable;
use App\Domain\Reconciliation\ValueObjects\ReconciliationResult;

/**
 * Selects the strategy from the subject's cargo type and primary measure and runs it. Strategies are
 * registered in the container (tag `reconciliation.strategies`); adding a cargo family means adding
 * one strategy, with no schema or consumer change.
 */
final readonly class ReconciliationEngine
{
    /** @var array<string, ReconciliationStrategyInterface> */
    private array $strategies;

    /**
     * @param  iterable<ReconciliationStrategyInterface>  $strategies
     */
    public function __construct(iterable $strategies = [])
    {
        $byKey = [];
        foreach ($strategies as $strategy) {
            $byKey[$strategy->key()->value] = $strategy;
        }
        $this->strategies = $byKey;
    }

    public function strategyFor(ReconciliationSubject $subject): ReconciliationStrategyKey
    {
        return ReconciliationStrategyKey::for($subject->reconciliationCargoType(), $subject->reconciliationPrimaryMeasure());
    }

    public function supports(ReconciliationSubject $subject): bool
    {
        return isset($this->strategies[$this->strategyFor($subject)->value]);
    }

    public function reconcile(ReconciliationSubject $subject): ReconciliationResult
    {
        $key = $this->strategyFor($subject);

        return ($this->strategies[$key->value] ?? throw new ReconciliationNotAvailable($key))->reconcile($subject);
    }
}
