<?php

declare(strict_types=1);

namespace App\Domain\Logistics\Services;

use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\MeasurementMethod;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Models\MeasurementEvent;
use App\Models\TransportLeg;
use App\Models\User;
use Carbon\CarbonImmutable;

final class MeasurementWriter
{
    public function weighbridge(User $actor, TransportLeg $leg, MeasurementPoint $point, WeighbridgeReading $reading, CarbonImmutable $measuredAt, DataConfidence $confidence, ?string $ticket, ?string $lat, ?string $lng, ?string $clientUuid = null): MeasurementEvent
    {
        $event = new MeasurementEvent;
        $event->forceFill([
            'operation_id' => $leg->operation_id,
            'transport_leg_id' => $leg->id,
            'point' => $point,
            'method' => MeasurementMethod::Weighbridge,
            'dimension' => Dimension::Mass,
            'quantity_base' => $reading->net->toStorage(),
            'gross_base' => $reading->gross?->toStorage(),
            'tare_base' => $reading->tare?->toStorage(),
            'original_value' => $reading->originalValue,
            'original_unit' => $reading->unit->value,
            'confidence' => $confidence,
            'measured_at' => $measuredAt,
            'ticket_number' => $ticket,
            'latitude' => $lat,
            'longitude' => $lng,
            'recorded_by_user_id' => $actor->id,
            'client_uuid' => $clientUuid,
        ])->save();

        return $event;
    }
}
