<?php

declare(strict_types=1);

namespace App\Domain\Sof\Services;

use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Services\OperationStateMachine;
use App\Domain\Operation\Services\TransitionCheck;
use App\Domain\Sof\Enums\SofMilestone;
use App\Models\Operation;
use App\Models\SofEvent;

/**
 * When the discharge-port SOF is ahead of the operation status, propose the next explicit step.
 * Nothing changes automatically: a person confirms the transition (with the SOF as reason).
 */
final readonly class StatusSuggestion
{
    public function __construct(private OperationStateMachine $machine) {}

    public function isBehind(Operation $operation, PortCallSnapshot $discharge): bool
    {
        $implied = $discharge->state->impliedDischargeStatus();

        return $implied !== null
            && ! $operation->status->isTerminal()
            && $operation->status !== OperationStatus::Draft
            && $operation->status->order() < $implied->order();
    }

    public function next(Operation $operation, PortCallSnapshot $discharge): ?TransitionCheck
    {
        if (! $this->isBehind($operation, $discharge)) {
            return null;
        }

        foreach ($this->machine->nextStatuses($operation->status) as $candidate) {
            if ($candidate !== OperationStatus::Cancelled) {
                return $this->machine->check($operation, $candidate);
            }
        }

        return null;
    }

    public function evidence(PortCallSnapshot $discharge): ?SofEvent
    {
        foreach ([SofMilestone::Sailed, SofMilestone::CompletedCargo, SofMilestone::CommencedCargo, SofMilestone::Berthed, SofMilestone::NorAccepted, SofMilestone::NorTendered, SofMilestone::Arrived] as $milestone) {
            if ($discharge->event($milestone) !== null) {
                return $discharge->event($milestone);
            }
        }

        return null;
    }

    /**
     * @return array<string, list<string>> operation status value => milestone values that put the SOF ahead of it
     */
    public static function milestonesAhead(): array
    {
        $arrival = [SofMilestone::Arrived, SofMilestone::NorTendered, SofMilestone::NorAccepted];
        $berth = [SofMilestone::Berthed];
        $work = [SofMilestone::CommencedCargo];
        $done = [SofMilestone::CompletedCargo, SofMilestone::Sailed];
        /** @return list<string> */
        $values = static function (array ...$groups): array {
            $list = [];
            foreach (array_merge(...$groups) as $milestone) {
                $list[] = $milestone->value;
            }

            return $list;
        };

        return [
            OperationStatus::Planned->value => $values($arrival, $berth, $work, $done),
            OperationStatus::Nominated->value => $values($arrival, $berth, $work, $done),
            OperationStatus::Arrived->value => $values($berth, $work, $done),
            OperationStatus::Berthed->value => $values($work, $done),
            OperationStatus::Discharging->value => $values($done),
        ];
    }
}
