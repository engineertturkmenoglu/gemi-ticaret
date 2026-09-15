<?php

declare(strict_types=1);

namespace App\Domain\Anomaly\Actions;

use App\Domain\Anomaly\Enums\AnomalyStatus;
use App\Domain\Anomaly\Exceptions\InvalidTriage;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Models\Anomaly;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * A person acknowledges, dismisses (with a reason) or reopens an anomaly. Resolution is left to detection.
 */
final readonly class TriageAnomaly
{
    public function __construct(
        private ConnectionInterface $db,
        private AuditLogger $audit,
    ) {}

    public function __invoke(User $actor, Anomaly $anomaly, AnomalyStatus $target, ?string $reason): Anomaly
    {
        $reason = $reason !== null ? trim($reason) : null;
        if ($target === AnomalyStatus::Dismissed && mb_strlen((string) $reason) < 5) {
            throw new InvalidTriage('reason', 'anomalies.errors.reason_required');
        }

        return $this->db->transaction(function () use ($actor, $anomaly, $target, $reason): Anomaly {
            $locked = Anomaly::query()->whereKey($anomaly->id)->lockForUpdate()->firstOrFail();
            if (! in_array($target, $locked->status->manualTargets(), true)) {
                throw new InvalidTriage('status', 'anomalies.errors.transition');
            }

            $from = $locked->status;
            Anomaly::withoutGenericAudit(fn () => $locked->forceFill([
                'status' => $target,
                'status_reason' => $reason !== '' ? $reason : null,
                'status_changed_by_user_id' => $actor->id,
                'status_changed_at' => CarbonImmutable::now('UTC'),
            ])->save());

            $this->audit->record(AuditEvent::AnomalyTriaged, $locked, ['status' => $from->value], ['status' => $target->value],
                metadata: ['rule' => $locked->rule->value, 'severity' => $locked->severity->value], reason: $reason !== '' ? $reason : null, actor: $actor);

            return $locked;
        });
    }
}
