<?php

declare(strict_types=1);

namespace App\Domain\Logistics\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Logistics\Exceptions\InvalidTrip;
use App\Models\TransportLeg;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;

final readonly class CancelTransportLeg
{
    public function __construct(
        private ConnectionInterface $db,
        private AuditLogger $audit,
    ) {}

    public function __invoke(User $actor, TransportLeg $leg, string $reason): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new InvalidTrip('reason', 'trips.errors.reason_required');
        }

        if ($leg->status === LegStatus::Delivered || $leg->status === LegStatus::Cancelled) {
            throw new InvalidTrip('reason', 'trips.errors.cannot_cancel');
        }

        $this->db->transaction(function () use ($actor, $leg, $reason): void {
            $previous = $leg->status;
            TransportLeg::withoutGenericAudit(fn () => $leg->forceFill(['status' => LegStatus::Cancelled, 'cancellation_reason' => $reason])->save());
            $this->audit->record(AuditEvent::TransportLegCancelled, $leg, ['status' => $previous->value], ['status' => LegStatus::Cancelled->value], reason: $reason, actor: $actor);
        });
    }
}
