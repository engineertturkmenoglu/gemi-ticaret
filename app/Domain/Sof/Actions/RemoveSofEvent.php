<?php

declare(strict_types=1);

namespace App\Domain\Sof\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Sof\Exceptions\InvalidSofEvent;
use App\Models\SofEvent;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;

final readonly class RemoveSofEvent
{
    public function __construct(
        private ConnectionInterface $db,
        private AuditLogger $audit,
    ) {}

    public function __invoke(User $actor, SofEvent $event, string $reason): void
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new InvalidSofEvent('reason', 'sof.errors.reason_required');
        }

        if ($event->loadMissing('operation')->operation->status->isTerminal()) {
            throw new InvalidSofEvent('reason', 'sof.errors.operation_closed');
        }

        $this->db->transaction(function () use ($actor, $event, $reason): void {
            SofEvent::withoutGenericAudit(function () use ($event, $reason): void {
                $event->forceFill(['deletion_reason' => $reason])->save();
                $event->delete();
            });

            $this->audit->record(AuditEvent::SofEventRemoved, $event, old: [
                'type' => $event->sof_event_type_id,
                'occurred_at' => $event->occurred_at->format('Y-m-d H:i:s'),
            ], reason: $reason, actor: $actor);
        });
    }
}
