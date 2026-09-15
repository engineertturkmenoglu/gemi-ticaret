<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\LiquidVolume;

use App\Domain\Reconciliation\Contracts\ReconciliationStrategyInterface;
use App\Domain\Reconciliation\Contracts\ReconciliationSubject;
use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotAvailable;
use App\Domain\Reconciliation\ValueObjects\ReconciliationResult;

/**
 * Liquid bulk reconciliation (ship's figures vs shore tanks, VCF, ROB/OBQ, vessel experience factor).
 *
 * Deliberately a stub (SPEC §3.5): the contract, inputs and volume standardisation exist, but the
 * strategy is NOT registered with the engine and refuses to produce figures, so no liquid cargo is
 * ever shown as "reconciled" before the specialty maths is implemented and tested.
 */
final class LiquidVolumeReconciliation implements ReconciliationStrategyInterface
{
    public function key(): ReconciliationStrategyKey
    {
        return ReconciliationStrategyKey::LiquidVolume;
    }

    public function version(): string
    {
        return 'liquid-volume@0-stub';
    }

    public function reconcile(ReconciliationSubject $subject): ReconciliationResult
    {
        throw new ReconciliationNotAvailable($this->key());
    }
}
