<?php

declare(strict_types=1);

namespace App\Domain\Logistics\Actions;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\Enums\AssetKind;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Logistics\Exceptions\InvalidTrip;
use App\Domain\Logistics\Services\IdentifierNormalizer;
use App\Domain\Logistics\Services\MeasurementWriter;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Services\CompanySequenceGenerator;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Domain\Reconciliation\Enums\TransportMode;
use App\Models\Operation;
use App\Models\OperationVessel;
use App\Models\TransportAsset;
use App\Models\TransportLeg;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * A truck weighed out at the port: creates the transport leg and its port weighbridge measurement.
 * Unknown plates are accepted as captured (field reality) and matched to the fleet register when known.
 * Idempotent on the client UUID so offline captures can be retried safely.
 */
final readonly class RecordTruckLoad
{
    public const array OPEN_FOR_TRIPS = [OperationStatus::Arrived, OperationStatus::Berthed, OperationStatus::Discharging, OperationStatus::Completed];

    private const int FUTURE_TOLERANCE_MINUTES = 30;

    public function __construct(
        private ConnectionInterface $db,
        private IdentifierNormalizer $normalizer,
        private CompanySequenceGenerator $sequences,
        private MeasurementWriter $measurements,
    ) {}

    public function __invoke(User $actor, Operation $operation, TruckLoadData $data): TransportLeg
    {
        if ($data->clientUuid !== null) {
            $existing = TransportLeg::query()->where('client_uuid', $data->clientUuid)->first();
            if ($existing !== null) {
                if ($existing->operation_id !== $operation->id) {
                    throw new InvalidTrip('client_uuid', 'trips.errors.client_uuid_reused');
                }

                return $existing;
            }
        }

        if (! in_array($operation->status, self::OPEN_FOR_TRIPS, true)) {
            throw new InvalidTrip('vehicle', 'trips.errors.operation_not_open');
        }

        if ($data->measuredAt->greaterThan(CarbonImmutable::now('UTC')->addMinutes(self::FUTURE_TOLERANCE_MINUTES))) {
            throw new InvalidTrip('measured_at', 'trips.errors.future');
        }

        $vehicle = $this->normalizer->normalize($data->vehicle);
        if (strlen($vehicle) < 2) {
            throw new InvalidTrip('vehicle', 'logistics.errors.identifier_invalid');
        }

        if ($data->carrier !== null && ! in_array(CounterpartyType::Carrier, $data->carrier->loadMissing('typeAssignments')->types(), true)) {
            throw new InvalidTrip('carrier', 'logistics.errors.not_a_carrier');
        }

        if ($data->driver !== null && $data->driver->isAnonymized()) {
            throw new InvalidTrip('driver', 'logistics.errors.driver_anonymized');
        }

        $parcel = $this->vessel($operation, $data->operationVessel);

        return $this->db->transaction(function () use ($actor, $operation, $data, $vehicle, $parcel): TransportLeg {
            $asset = TransportAsset::query()->where('kind', AssetKind::Truck)->where('identifier', $vehicle)->first();
            $trailer = $data->trailer !== null
                ? TransportAsset::query()->where('kind', AssetKind::Trailer)->where('identifier', $this->normalizer->normalize($data->trailer))->first()
                : null;

            $leg = new TransportLeg;
            $leg->forceFill([
                'operation_id' => $operation->id,
                'operation_vessel_id' => $parcel?->id,
                'sequence' => $this->sequences->next('transport_leg:'.$operation->id),
                'mode' => TransportMode::Truck,
                'status' => LegStatus::InTransit,
                'carrier_id' => $data->carrier !== null ? $data->carrier->id : $asset?->carrier_id,
                'asset_id' => $asset?->id,
                'trailer_asset_id' => $trailer?->id,
                'driver_id' => $data->driver?->id,
                'vehicle_identifier' => $vehicle,
                'vehicle_display' => mb_strtoupper(trim($data->vehicle)),
                'trailer_identifier' => $data->trailer !== null ? $this->normalizer->normalize($data->trailer) : null,
                'waybill_number' => $data->waybillNumber,
                'destination' => $data->destination,
                'seal_numbers' => array_values(array_unique(array_filter(array_map('trim', $data->sealNumbers)))) ?: null,
                'departed_at' => $data->measuredAt,
                'client_uuid' => $data->clientUuid,
                'created_by_user_id' => $actor->id,
            ])->save();

            $this->measurements->weighbridge($actor, $leg, MeasurementPoint::WeighbridgePort, $data->reading, $data->measuredAt, $data->confidence, $data->ticketNumber, $data->latitude, $data->longitude);

            return $leg;
        });
    }

    /**
     * Which ship the truck came off. One vessel on the operation needs no saying; three do, and a
     * trip that could have come off any of them is worse than no trip at all.
     */
    private function vessel(Operation $operation, ?OperationVessel $given): ?OperationVessel
    {
        if ($given !== null) {
            if ($given->operation_id !== $operation->id) {
                throw new InvalidTrip('vessel', 'trips.errors.vessel_not_on_operation');
            }

            return $given;
        }

        $parcels = $operation->operationVessels()->orderBy('sequence')->get();
        if ($parcels->count() > 1) {
            throw new InvalidTrip('vessel', 'trips.errors.vessel_required');
        }

        return $parcels->first();
    }
}
