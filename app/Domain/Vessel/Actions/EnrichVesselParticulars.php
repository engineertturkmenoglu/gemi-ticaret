<?php

declare(strict_types=1);

namespace App\Domain\Vessel\Actions;

use App\Domain\Vessel\Contracts\VesselDataProviderInterface;
use App\Domain\Vessel\ValueObjects\ImoNumber;
use App\Models\Vessel;

/**
 * Fills only the particulars the user left empty; data entered by people is never overwritten by a
 * provider. The source and fetch time are recorded, and the change is audited via the model.
 */
final readonly class EnrichVesselParticulars
{
    public function __construct(private VesselDataProviderInterface $provider) {}

    /**
     * @return list<string> attributes that were filled
     */
    public function __invoke(Vessel $vessel): array
    {
        if (! $this->provider->isAvailable() || $vessel->imo_number === null) {
            return [];
        }

        $particulars = $this->provider->lookupByImo(ImoNumber::fromString($vessel->imo_number));

        if ($particulars === null) {
            return [];
        }

        $candidates = [
            'vessel_type' => $particulars->type,
            'flag_country_code' => $particulars->flagCountryCode,
            'mmsi' => $particulars->mmsi,
            'call_sign' => $particulars->callSign,
            'year_built' => $particulars->yearBuilt,
            'deadweight_kg' => $particulars->deadweight?->toStorage(),
            'gross_tonnage' => $particulars->grossTonnage,
        ];

        $filled = [];
        foreach ($candidates as $attribute => $value) {
            $isEmpty = $vessel->getAttribute($attribute) === null
                || ($attribute === 'vessel_type' && $vessel->vessel_type->value === 'other');

            if ($value !== null && $isEmpty) {
                $vessel->setAttribute($attribute, $value);
                $filled[] = $attribute;
            }
        }

        if ($filled !== []) {
            $vessel->particulars_source = $particulars->source;
            $vessel->particulars_fetched_at = now();
            $vessel->save();
        }

        return $filled;
    }
}
