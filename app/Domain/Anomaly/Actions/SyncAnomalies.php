<?php

declare(strict_types=1);

namespace App\Domain\Anomaly\Actions;

use App\Domain\Anomaly\Enums\AnomalyStatus;
use App\Domain\Anomaly\Services\AnomalyDetector;
use App\Models\Anomaly;
use App\Models\Operation;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Runs detection for an operation and reconciles stored anomalies with the findings — idempotent:
 *   new finding            → open
 *   still present          → refreshed (severity, context, last detected)
 *   resolved, back again   → reopened
 *   gone (open/acknowledged) → resolved by the system
 *   dismissed              → stays dismissed (a person decided), context refreshed
 */
final readonly class SyncAnomalies
{
    public function __construct(
        private ConnectionInterface $db,
        private AnomalyDetector $detector,
    ) {}

    /**
     * @return array{created: int, reopened: int, resolved: int, active: int}
     */
    public function __invoke(Operation $operation): array
    {
        $now = CarbonImmutable::now('UTC');
        $findings = $this->detector->detect($operation, $now);

        return $this->db->transaction(function () use ($operation, $findings, $now): array {
            Operation::query()->whereKey($operation->id)->lockForUpdate()->first();

            $existing = Anomaly::query()->where('operation_id', $operation->id)->get()->keyBy('dedupe_key');
            $seen = [];
            $counts = ['created' => 0, 'reopened' => 0, 'resolved' => 0, 'active' => 0];

            foreach ($findings as $finding) {
                $key = $finding->dedupeKey();
                if (isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;

                $values = [
                    'severity' => $finding->severity,
                    'context' => $finding->context,
                    'dimension' => $finding->quantity?->dimension,
                    'quantity_base' => $finding->quantity?->toStorage(),
                    'last_detected_at' => $now,
                ];

                /** @var Anomaly|null $anomaly */
                $anomaly = $existing->get($key);
                if ($anomaly === null) {
                    $anomaly = new Anomaly;
                    $anomaly->forceFill([
                        ...$values,
                        'operation_id' => $operation->id,
                        'rule' => $finding->rule,
                        'subject_type' => $finding->subjectType,
                        'subject_id' => $finding->subjectId,
                        'dedupe_key' => $key,
                        'status' => AnomalyStatus::Open,
                        'first_detected_at' => $now,
                    ])->save();
                    $counts['created']++;
                    $counts['active']++;

                    continue;
                }

                if ($anomaly->status === AnomalyStatus::Resolved) {
                    $anomaly->forceFill([...$values, 'status' => AnomalyStatus::Open, 'resolved_at' => null, 'status_reason' => null, 'status_changed_by_user_id' => null, 'status_changed_at' => $now])->save();
                    $counts['reopened']++;
                } else {
                    // Routine refresh is not a business event worth an audit entry per detection run.
                    Anomaly::withoutGenericAudit(fn () => $anomaly->forceFill($values)->save());
                }
                if ($anomaly->status->isActive()) {
                    $counts['active']++;
                }
            }

            foreach ($existing as $key => $anomaly) {
                if (! isset($seen[$key]) && $anomaly->status->isActive()) {
                    $anomaly->forceFill(['status' => AnomalyStatus::Resolved, 'resolved_at' => $now, 'status_reason' => null, 'status_changed_by_user_id' => null, 'status_changed_at' => $now])->save();
                    $counts['resolved']++;
                }
            }

            return $counts;
        });
    }
}
