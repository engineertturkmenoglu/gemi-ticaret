<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Anomaly\Actions\SyncAnomalies;
use App\Models\Operation;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Re-detects an operation's anomalies in the dispatcher's tenant. Unique until processing, so a burst of
 * captures queues one run, and a change made while a run is in progress queues the next.
 */
final class DetectOperationAnomalies implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $operationId) {}

    public function uniqueId(): string
    {
        return (string) $this->operationId;
    }

    public function handle(SyncAnomalies $sync): void
    {
        $operation = Operation::query()->find($this->operationId);
        if ($operation !== null) {
            $sync($operation);
        }
    }
}
