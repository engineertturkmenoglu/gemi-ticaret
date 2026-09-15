<?php

declare(strict_types=1);

namespace App\Domain\Logistics\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Logistics\Exceptions\InvalidTrip;
use App\Domain\Logistics\Services\MeasurementWriter;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Models\MeasurementEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Corrects a weighbridge measurement by recording a new one that supersedes the old; both remain.
 */
final readonly class SupersedeMeasurement
{
    public function __construct(
        private ConnectionInterface $db,
        private MeasurementWriter $measurements,
        private AuditLogger $audit,
    ) {}

    public function __invoke(User $actor, MeasurementEvent $measurement, WeighbridgeReading $reading, DataConfidence $confidence, ?string $ticketNumber, string $reason): MeasurementEvent
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new InvalidTrip('reason', 'trips.errors.reason_required');
        }

        return $this->db->transaction(function () use ($actor, $measurement, $reading, $confidence, $ticketNumber, $reason): MeasurementEvent {
            $locked = MeasurementEvent::query()->whereKey($measurement->id)->lockForUpdate()->firstOrFail();
            if ($locked->superseded_at !== null || $locked->transport_leg_id === null) {
                throw new InvalidTrip('measurement', 'trips.errors.already_superseded');
            }

            $leg = $locked->loadMissing('leg')->leg;
            if ($leg === null) {
                throw new InvalidTrip('measurement', 'trips.errors.already_superseded');
            }

            $replacement = $this->measurements->weighbridge($actor, $leg, $locked->point, $reading, $locked->measured_at, $confidence, $ticketNumber ?? $locked->ticket_number, $locked->latitude, $locked->longitude);

            MeasurementEvent::withoutGenericAudit(fn () => $locked->forceFill([
                'superseded_by_id' => $replacement->id,
                'superseded_at' => CarbonImmutable::now('UTC'),
                'supersede_reason' => $reason,
            ])->save());

            $this->audit->record(AuditEvent::MeasurementSuperseded, $locked,
                ['quantity_base' => $locked->quantity_base, 'gross_base' => $locked->gross_base, 'tare_base' => $locked->tare_base],
                ['quantity_base' => $replacement->quantity_base, 'gross_base' => $replacement->gross_base, 'tare_base' => $replacement->tare_base],
                metadata: ['replacement' => $replacement->ulid], reason: $reason, actor: $actor);

            return $replacement;
        });
    }
}
