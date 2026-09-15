<?php

declare(strict_types=1);

namespace App\Domain\Operation\Services;

use App\Domain\Operation\Enums\OperationStatus as S;
use App\Domain\Sof\Enums\PortSide;
use App\Domain\Sof\Enums\SofMilestone;
use App\Models\Operation;

/**
 * The only definition of which status changes exist and what each one requires.
 */
final class OperationStateMachine
{
    /**
     * @return list<S>
     */
    public function nextStatuses(S $from): array
    {
        return match ($from) {
            S::Draft => [S::Planned, S::Cancelled],
            S::Planned => [S::Nominated, S::Cancelled],
            S::Nominated => [S::Arrived, S::Cancelled],
            S::Arrived => [S::Berthed, S::Cancelled],
            S::Berthed => [S::Discharging, S::Cancelled],
            S::Discharging => [S::Completed],
            S::Completed => [S::Reconciled],
            S::Reconciled => [S::Closed],
            S::Closed, S::Cancelled => [],
        };
    }

    public function check(Operation $operation, S $to): TransitionCheck
    {
        $requiresReason = $to === S::Cancelled;

        if (! in_array($to, $this->nextStatuses($operation->status), true)) {
            return new TransitionCheck($to, ['operations.blockers.not_allowed'], $requiresReason);
        }

        $blockers = [];

        if (in_array($to, [S::Nominated, S::Arrived], true) && $operation->vessel_id === null) {
            $blockers[] = 'operations.blockers.vessel_required';
        }

        if ($to === S::Nominated && $operation->eta_discharge === null) {
            $blockers[] = 'operations.blockers.eta_required';
        }

        if (in_array($to, [S::Discharging, S::Completed], true) && $operation->bl_quantity_base === null) {
            $blockers[] = 'operations.blockers.bl_quantity_required';
        }

        if ($to === S::Completed && $this->sofContradictsCompletion($operation)) {
            // Evidence first: once a discharge SOF is kept, completion must be recorded in it.
            $blockers[] = 'operations.blockers.sof_not_completed';
        }

        if ($to === S::Reconciled) {
            // Reconciliation runs arrive in Phase 4; until then this status is unreachable by design.
            $blockers[] = 'operations.blockers.reconciliation_required';
        }

        return new TransitionCheck($to, $blockers, $requiresReason);
    }

    private function sofContradictsCompletion(Operation $operation): bool
    {
        $discharge = $operation->sofEvents()->where('port_side', PortSide::Discharge->value);

        return (clone $discharge)->exists()
            && ! $discharge->whereHas('type', fn ($q) => $q->where('milestone', SofMilestone::CompletedCargo->value))->exists();
    }

    /**
     * @return list<TransitionCheck>
     */
    public function available(Operation $operation): array
    {
        return array_map(fn (S $to): TransitionCheck => $this->check($operation, $to), $this->nextStatuses($operation->status));
    }
}
