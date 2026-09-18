<?php

declare(strict_types=1);

namespace App\Domain\Operation\Actions;

use App\Domain\Operation\Exceptions\InvalidOperation;
use App\Domain\Operation\Services\OperationVesselRegistry;
use App\Models\OperationVessel;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;

/**
 * Takes a vessel off an operation — only while nothing has been measured against her. Once a truck
 * has been weighed out of her hold, or her bill of lading has been recorded, the parcel stays: the
 * evidence would otherwise lose the ship it came from.
 */
final readonly class DetachVesselFromOperation
{
    public function __construct(
        private ConnectionInterface $db,
        private OperationVesselRegistry $registry,
    ) {}

    public function __invoke(User $actor, OperationVessel $parcel): void
    {
        $this->db->transaction(function () use ($parcel): void {
            if ($parcel->transportLegs()->exists()) {
                throw new InvalidOperation('vessel', 'operations.errors.vessel_has_trips');
            }
            if ($parcel->figures()->exists()) {
                throw new InvalidOperation('vessel', 'operations.errors.vessel_has_figures');
            }

            $operation = $parcel->loadMissing('operation')->operation;
            $parcel->delete();

            $this->registry->syncLead($operation);
        });
    }
}
