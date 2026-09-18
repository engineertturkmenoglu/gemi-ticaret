<?php

declare(strict_types=1);

namespace App\Domain\Operation\Services;

use App\Models\Operation;
use App\Models\OperationVessel;
use Illuminate\Database\Eloquent\Collection;

/**
 * The vessels of an operation, and the one derived fact about them: `operations.vessel_id` is the
 * lead vessel — the first parcel — never a separate truth. Everything that only makes sense once
 * per port call (laytime, the statement of facts, the vessel headline) reads the lead.
 */
final readonly class OperationVesselRegistry
{
    /**
     * @return Collection<int, OperationVessel>
     */
    public function all(Operation $operation): Collection
    {
        return $operation->operationVessels()->with('vessel:id,ulid,name,imo_number')->get();
    }

    public function lead(Operation $operation): ?OperationVessel
    {
        return $operation->operationVessels()->orderBy('sequence')->first();
    }

    public function count(Operation $operation): int
    {
        return $operation->operationVessels()->count();
    }

    /**
     * A parcel of this operation by its public id — the only way a request may name one, so a
     * parcel of somebody else's operation cannot be attached to this one's trips.
     */
    public function find(Operation $operation, string $ulid): ?OperationVessel
    {
        return $operation->operationVessels()->where('ulid', $ulid)->first();
    }

    /**
     * The next free position at the discharge port.
     */
    public function nextSequence(Operation $operation): int
    {
        return (int) $operation->operationVessels()->max('sequence') + 1;
    }

    /**
     * Brings `operations.vessel_id` back in line with the parcels. Called inside the transaction of
     * every action that adds or removes one.
     */
    public function syncLead(Operation $operation): void
    {
        $lead = $this->lead($operation);
        if ($operation->vessel_id === $lead?->vessel_id) {
            return;
        }

        $operation->forceFill(['vessel_id' => $lead?->vessel_id])->save();
        $operation->unsetRelation('vessel')->unsetRelation('operationVessels');
    }

    /**
     * Options for a vessel picker: parcel id => vessel name.
     *
     * @return array<string, string>
     */
    public function options(Operation $operation): array
    {
        return $this->all($operation)
            ->mapWithKeys(fn (OperationVessel $parcel): array => [$parcel->ulid => $parcel->vessel->name])
            ->all();
    }
}
