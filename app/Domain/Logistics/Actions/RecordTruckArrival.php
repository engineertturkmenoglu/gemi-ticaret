<?php

declare(strict_types=1);

namespace App\Domain\Logistics\Actions;

use App\Domain\Logistics\DTOs\TruckArrivalData;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Logistics\Exceptions\InvalidTrip;
use App\Domain\Logistics\Services\MeasurementWriter;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Models\MeasurementEvent;
use App\Models\TransportLeg;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

final readonly class RecordTruckArrival
{
    public function __construct(
        private ConnectionInterface $db,
        private MeasurementWriter $measurements,
    ) {}

    public function __invoke(User $actor, TransportLeg $leg, TruckArrivalData $data): TransportLeg
    {
        return $this->db->transaction(function () use ($actor, $leg, $data): TransportLeg {
            $locked = TransportLeg::query()->whereKey($leg->id)->lockForUpdate()->firstOrFail();

            // A retried offline arrival (same client UUID) is a no-op, not an error.
            if ($data->clientUuid !== null) {
                $previous = MeasurementEvent::query()->where('client_uuid', $data->clientUuid)->first();
                if ($previous !== null) {
                    if ($previous->transport_leg_id !== $locked->id) {
                        throw new InvalidTrip('client_uuid', 'trips.errors.client_uuid_reused');
                    }

                    return $locked;
                }
            }

            if ($locked->status !== LegStatus::InTransit) {
                throw new InvalidTrip('leg', 'trips.errors.leg_not_in_transit');
            }

            if ($data->measuredAt->greaterThan(CarbonImmutable::now('UTC')->addMinutes(30))) {
                throw new InvalidTrip('measured_at', 'trips.errors.future');
            }

            // Tickets are entered to the minute, so the same minute as departure cannot be told apart.
            if ($locked->departed_at !== null && $data->measuredAt->lessThan($locked->departed_at)) {
                throw new InvalidTrip('measured_at', 'trips.errors.arrival_before_departure');
            }

            $this->measurements->weighbridge($actor, $locked, MeasurementPoint::WeighbridgeDestination, $data->reading, $data->measuredAt, $data->confidence, $data->ticketNumber, $data->latitude, $data->longitude, $data->clientUuid);

            TransportLeg::withoutGenericAudit(fn () => $locked->forceFill(['status' => LegStatus::Delivered, 'arrived_at' => $data->measuredAt])->save());

            $leg->setRawAttributes($locked->getAttributes(), true);

            return $leg;
        });
    }
}
