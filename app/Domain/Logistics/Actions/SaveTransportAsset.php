<?php

declare(strict_types=1);

namespace App\Domain\Logistics\Actions;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Logistics\Enums\AssetKind;
use App\Domain\Logistics\Exceptions\InvalidFleetRecord;
use App\Domain\Logistics\Services\IdentifierNormalizer;
use App\Domain\Logistics\ValueObjects\ContainerNumber;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Models\Counterparty;
use App\Models\TransportAsset;
use Brick\Math\BigDecimal;

final readonly class SaveTransportAsset
{
    public function __construct(private IdentifierNormalizer $normalizer) {}

    public function __invoke(AssetKind $kind, string $identifier, ?Counterparty $carrier, ?Quantity $capacity, ?Quantity $tare, ?string $notes, ?TransportAsset $asset = null): TransportAsset
    {
        $normalized = $this->normalizer->normalize($identifier);

        if (strlen($normalized) < 2) {
            throw new InvalidFleetRecord('identifier', 'logistics.errors.identifier_invalid');
        }

        if ($kind === AssetKind::Container && ! ContainerNumber::isValid($normalized)) {
            throw new InvalidFleetRecord('identifier', 'logistics.errors.container_number');
        }

        if ($carrier !== null && ! in_array(CounterpartyType::Carrier, $carrier->loadMissing('typeAssignments')->types(), true)) {
            throw new InvalidFleetRecord('carrier', 'logistics.errors.not_a_carrier');
        }

        foreach (['capacity' => $capacity, 'tare' => $tare] as $field => $quantity) {
            if ($quantity !== null && ($quantity->dimension !== Dimension::Mass || ! $quantity->base->isPositive())) {
                throw new InvalidFleetRecord($field, 'logistics.errors.mass_positive');
            }
        }

        if ($capacity !== null && $tare !== null && BigDecimal::of($tare->toStorage())->isGreaterThanOrEqualTo(BigDecimal::of($capacity->toStorage()))) {
            throw new InvalidFleetRecord('tare', 'logistics.errors.tare_exceeds_capacity');
        }

        $duplicate = TransportAsset::query()->where('kind', $kind)->where('identifier', $normalized)
            ->when($asset, fn ($q, TransportAsset $a) => $q->whereKeyNot($a->id))->exists();
        if ($duplicate) {
            throw new InvalidFleetRecord('identifier', 'logistics.errors.identifier_exists');
        }

        $asset ??= new TransportAsset;
        $asset->fill([
            'kind' => $kind,
            'identifier' => $normalized,
            'display_identifier' => mb_strtoupper(trim($identifier)),
            'carrier_id' => $carrier?->id,
            'capacity_kg' => $capacity?->toStorage(),
            'tare_kg' => $tare?->toStorage(),
            'notes' => $notes,
        ])->save();

        return $asset;
    }
}
