<?php

declare(strict_types=1);

namespace App\Domain\Operation\Services;

use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Time\Services\DisplayTime;
use App\Models\Operation;
use App\Models\OperationStatusChange;

/**
 * An operation's lifecycle as a strip: what is done (and when), where it stands, what is ahead. Read from the
 * recorded status history, so the date beside a step is the day it was really reached.
 */
final readonly class OperationLifecycle
{
    public function __construct(private DisplayTime $time) {}

    /**
     * @return array{steps: list<array{status: OperationStatus, state: string, date: string|null}>, stepNumber: int, stepperPct: int, nextStep: OperationStatus|null}
     */
    public function for(Operation $operation): array
    {
        $flow = array_filter(OperationStatus::cases(), fn (OperationStatus $status) => $status !== OperationStatus::Cancelled);
        // The first time each status was reached; the history is loaded newest first, so the earliest wins.
        $reached = $operation->statusChanges->keyBy(fn (OperationStatusChange $change): string => $change->to_status->value);
        $current = $operation->status;
        $position = $current === OperationStatus::Cancelled ? count($flow) - 1 : $current->order();

        $steps = [];
        foreach ($flow as $index => $status) {
            $change = $reached->get($status->value);
            $steps[] = [
                'status' => $status,
                'state' => match (true) {
                    $index < $position => 'done',
                    $index === $position => 'current',
                    default => 'ahead',
                },
                'date' => $change instanceof OperationStatusChange ? $this->time->local($change->changed_at)->isoFormat('D MMM') : null,
            ];
        }

        $next = $flow[$position + 1] ?? null;

        return [
            'steps' => $steps,
            'stepNumber' => $position + 1,
            'stepperPct' => (int) round($position / (count($flow) - 1) * 100),
            'nextStep' => $current->isTerminal() ? null : $next,
        ];
    }
}
