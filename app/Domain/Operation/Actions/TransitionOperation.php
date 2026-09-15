<?php

declare(strict_types=1);

namespace App\Domain\Operation\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Exceptions\InvalidOperation;
use App\Domain\Operation\Services\OperationStateMachine;
use App\Models\Operation;
use App\Models\OperationStatusChange;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

final readonly class TransitionOperation
{
    public function __construct(
        private ConnectionInterface $db,
        private OperationStateMachine $machine,
        private AuditLogger $audit,
    ) {}

    public function __invoke(User $actor, Operation $operation, OperationStatus $to, ?string $reason = null): Operation
    {
        return $this->db->transaction(function () use ($actor, $operation, $to, $reason): Operation {
            // Re-read under lock: two people clicking at once must not both win.
            $locked = Operation::query()->whereKey($operation->id)->lockForUpdate()->firstOrFail();

            $check = $this->machine->check($locked, $to);
            if (! $check->allowed()) {
                throw new InvalidOperation('status', $check->blockers[0]);
            }

            $reason = $reason !== null ? trim($reason) : null;
            if ($check->requiresReason && ($reason === null || $reason === '')) {
                throw new InvalidOperation('reason', 'operations.errors.reason_required');
            }

            $from = $locked->status;
            $now = CarbonImmutable::now('UTC');

            Operation::withoutGenericAudit(fn () => $locked->forceFill([
                'status' => $to,
                'status_changed_at' => $now,
                'cancellation_reason' => $to === OperationStatus::Cancelled ? $reason : $locked->cancellation_reason,
            ])->save());

            $change = new OperationStatusChange;
            $change->forceFill([
                'operation_id' => $locked->id,
                'from_status' => $from,
                'to_status' => $to,
                'reason' => $reason,
                'changed_by_user_id' => $actor->id,
                'changed_at' => $now,
            ])->save();

            $this->audit->record(AuditEvent::OperationStatusChanged, $locked, ['status' => $from->value], ['status' => $to->value], reason: $reason, actor: $actor);

            $operation->setRawAttributes($locked->getAttributes(), true);

            return $operation;
        });
    }
}
