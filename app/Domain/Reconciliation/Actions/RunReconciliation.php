<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Reconciliation\Services\ReconciliationEngine;
use App\Models\Operation;
use App\Models\ReconciliationRun;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;

/**
 * Calculates the operation's reconciliation and stores it. When nothing changed since the latest run
 * (same inputs, same engine version) that run is returned instead of storing a duplicate.
 */
final readonly class RunReconciliation
{
    public function __construct(
        private ConnectionInterface $db,
        private ReconciliationEngine $engine,
        private AuditLogger $audit,
    ) {}

    /**
     * @return array{run: ReconciliationRun, created: bool}
     */
    public function __invoke(User $actor, Operation $operation): array
    {
        $result = $this->engine->reconcile($operation);

        return $this->db->transaction(function () use ($actor, $operation, $result): array {
            // Serialize concurrent runs of the same operation.
            Operation::query()->whereKey($operation->id)->lockForUpdate()->first();

            $latest = ReconciliationRun::query()->where('operation_id', $operation->id)->latest('id')->first();
            if ($latest !== null && $latest->input_hash === $result->inputHash && $latest->engine_version === $result->engineVersion) {
                return ['run' => $latest, 'created' => false];
            }

            $run = new ReconciliationRun;
            ReconciliationRun::withoutGenericAudit(fn () => $run->forceFill([
                'operation_id' => $operation->id,
                'strategy' => $result->strategy,
                'engine_version' => $result->engineVersion,
                'stage' => $result->stage,
                'input_hash' => (string) $result->inputHash,
                'fingerprint' => $result->fingerprint(),
                'dimension' => $result->reference->dimension,
                'reference_base' => $result->reference->toStorage(),
                'variance_base' => $result->varianceAbs->toStorage(),
                'variance_pct' => $result->variancePct->toString(),
                'within_tolerance' => $result->withinTolerance,
                'exposure_amount' => $result->financialExposure?->toStorage(),
                'exposure_currency' => $result->financialExposure?->currency,
                'confidence' => $result->confidence,
                'result' => $result->jsonSerialize(),
                'run_by_user_id' => $actor->id,
            ])->save());

            $this->audit->record(AuditEvent::ReconciliationRun, $run, [], [
                'stage' => $result->stage->value,
                'variance_base' => $run->variance_base,
                'variance_pct' => $run->variance_pct,
                'within_tolerance' => $run->within_tolerance,
                'exposure' => $result->financialExposure?->toStorage(),
                'exposure_currency' => $result->financialExposure?->currency,
            ], metadata: ['operation' => $operation->ulid, 'engine_version' => $result->engineVersion, 'input_hash' => $result->inputHash, 'fingerprint' => $run->fingerprint], actor: $actor);

            return ['run' => $run, 'created' => true];
        });
    }
}
