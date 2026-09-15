<?php

declare(strict_types=1);

namespace App\Domain\Anomaly\Services;

use App\Jobs\DetectOperationAnomalies;

/**
 * Queues re-detection when evidence of an operation changes. Bulk writers (seeders, imports) pause it
 * and trigger once at the end instead of once per record.
 */
final class AnomalyDetectionTrigger
{
    private static int $paused = 0;

    public static function operationChanged(?int $operationId): void
    {
        if ($operationId === null || self::$paused > 0) {
            return;
        }

        DetectOperationAnomalies::dispatch($operationId)->afterCommit();
    }

    /**
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public static function paused(callable $callback): mixed
    {
        self::$paused++;

        try {
            return $callback();
        } finally {
            self::$paused--;
        }
    }
}
