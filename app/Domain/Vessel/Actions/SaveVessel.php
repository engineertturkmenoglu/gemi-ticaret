<?php

declare(strict_types=1);

namespace App\Domain\Vessel\Actions;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Vessel\DTOs\VesselData;
use App\Jobs\RefreshVesselPosition;
use App\Models\Vessel;
use App\Support\Tenancy\TenantContext;
use InvalidArgumentException;

final class SaveVessel
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function __invoke(VesselData $data, ?Vessel $vessel = null): Vessel
    {
        if ($data->deadweight !== null && $data->deadweight->dimension !== Dimension::Mass) {
            throw new InvalidArgumentException('Deadweight must be a mass.');
        }

        $vessel ??= new Vessel;
        $identifiersChanged = $vessel->imo_number !== $data->imo?->value || $vessel->mmsi !== $data->mmsi;
        $vessel->fill([
            'name' => $data->name,
            'vessel_type' => $data->type,
            'imo_number' => $data->imo?->value,
            'flag_country_code' => $data->flagCountryCode,
            'mmsi' => $data->mmsi,
            'call_sign' => $data->callSign,
            'year_built' => $data->yearBuilt,
            'deadweight_kg' => $data->deadweight?->toStorage(),
            'gross_tonnage' => $data->grossTonnage,
            'notes' => $data->notes,
        ])->save();

        // A new or corrected identifier is worth asking about; the answer arrives on the queue, not in this request.
        if ($identifiersChanged && ($vessel->imo_number !== null || $vessel->mmsi !== null)) {
            RefreshVesselPosition::dispatch($this->tenant->requireCompany()->id, $vessel->id);
        }

        return $vessel;
    }
}
