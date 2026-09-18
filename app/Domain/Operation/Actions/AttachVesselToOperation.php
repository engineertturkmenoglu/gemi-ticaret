<?php

declare(strict_types=1);

namespace App\Domain\Operation\Actions;

use App\Domain\Operation\Exceptions\InvalidOperation;
use App\Domain\Operation\Services\OperationVesselRegistry;
use App\Models\Operation;
use App\Models\OperationVessel;
use App\Models\User;
use App\Models\Vessel;
use Illuminate\Database\ConnectionInterface;

/**
 * Puts a vessel on an operation as a parcel of the cargo. The first one becomes the lead vessel;
 * every later one can carry her own bill of lading, her own trucks and her own chain.
 */
final readonly class AttachVesselToOperation
{
    public function __construct(
        private ConnectionInterface $db,
        private OperationVesselRegistry $registry,
    ) {}

    public function __invoke(User $actor, Operation $operation, Vessel $vessel, ?string $notes = null): OperationVessel
    {
        if ($operation->status->isTerminal()) {
            throw new InvalidOperation('vessel', 'operations.errors.vessel_operation_closed');
        }

        return $this->db->transaction(function () use ($actor, $operation, $vessel, $notes): OperationVessel {
            if ($this->registry->all($operation)->contains('vessel_id', $vessel->id)) {
                throw new InvalidOperation('vessel', 'operations.errors.vessel_already_on_operation');
            }

            $parcel = new OperationVessel;
            $parcel->forceFill([
                'operation_id' => $operation->id,
                'vessel_id' => $vessel->id,
                'sequence' => $this->registry->nextSequence($operation),
                'notes' => $notes !== null && trim($notes) !== '' ? trim($notes) : null,
                'created_by_user_id' => $actor->id,
            ])->save();

            $this->registry->syncLead($operation);

            return $parcel;
        });
    }
}
