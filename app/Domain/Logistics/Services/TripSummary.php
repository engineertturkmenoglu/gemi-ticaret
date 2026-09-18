<?php

declare(strict_types=1);

namespace App\Domain\Logistics\Services;

use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Models\Operation;
use Illuminate\Database\ConnectionInterface;

/**
 * Aggregate trip figures for an operation, computed in SQL (bounded, no per-row loading).
 * Only current (not superseded) measurements of non-cancelled legs count.
 */
final readonly class TripSummary
{
    /** Key of the bucket holding trips that name no vessel. */
    public const int UNASSIGNED = 0;

    public function __construct(private ConnectionInterface $db) {}

    /**
     * @return array{legs: int, in_transit: int, delivered: int, cancelled: int, port_net: Quantity, destination_net_delivered: Quantity, port_net_delivered: Quantity}
     */
    public function for(Operation $operation): array
    {
        $counts = $this->db->table('transport_legs')
            ->where('company_id', $operation->company_id)
            ->where('operation_id', $operation->id)
            ->selectRaw('status, count(*) as c')
            ->groupBy('status')
            ->pluck('c', 'status');

        $sum = function (MeasurementPoint $point, bool $deliveredOnly) use ($operation): string {
            return (string) ($this->db->table('measurement_events as m')
                ->join('transport_legs as l', 'l.id', '=', 'm.transport_leg_id')
                ->where('m.company_id', $operation->company_id)
                ->where('m.operation_id', $operation->id)
                ->where('m.point', $point->value)
                ->whereNull('m.superseded_at')
                ->where('l.status', $deliveredOnly ? '=' : '!=', $deliveredOnly ? LegStatus::Delivered->value : LegStatus::Cancelled->value)
                ->sum('m.quantity_base') ?: '0');
        };

        $mass = fn (string $value): Quantity => Quantity::fromStorage($value, Dimension::Mass);

        return [
            'legs' => (int) $counts->sum(),
            'in_transit' => (int) ($counts[LegStatus::InTransit->value] ?? 0),
            'delivered' => (int) ($counts[LegStatus::Delivered->value] ?? 0),
            'cancelled' => (int) ($counts[LegStatus::Cancelled->value] ?? 0),
            'port_net' => $mass($sum(MeasurementPoint::WeighbridgePort, false)),
            'port_net_delivered' => $mass($sum(MeasurementPoint::WeighbridgePort, true)),
            'destination_net_delivered' => $mass($sum(MeasurementPoint::WeighbridgeDestination, true)),
        ];
    }

    /**
     * The same figures, split by the vessel each truck was loaded from. Two grouped queries, so a
     * thousand trips off three ships cost the same as one summary. Trips that name no vessel land
     * under self::UNASSIGNED, which keeps the split adding up to the operation total.
     *
     * @return array<int, array{legs: int, in_transit: int, delivered: int, cancelled: int, port_net: Quantity, destination_net_delivered: Quantity, port_net_delivered: Quantity}>
     */
    public function perVessel(Operation $operation): array
    {
        $mass = fn (string $value): Quantity => Quantity::fromStorage($value === '' ? '0' : $value, Dimension::Mass);

        $counts = $this->db->table('transport_legs')
            ->where('company_id', $operation->company_id)
            ->where('operation_id', $operation->id)
            ->selectRaw('coalesce(operation_vessel_id, ?) as parcel, status, count(*) as c', [self::UNASSIGNED])
            ->groupBy('parcel', 'status')
            ->get();

        $sums = $this->db->table('measurement_events as m')
            ->join('transport_legs as l', 'l.id', '=', 'm.transport_leg_id')
            ->where('m.company_id', $operation->company_id)
            ->where('m.operation_id', $operation->id)
            ->whereIn('m.point', [MeasurementPoint::WeighbridgePort->value, MeasurementPoint::WeighbridgeDestination->value])
            ->whereNull('m.superseded_at')
            ->selectRaw('coalesce(l.operation_vessel_id, ?) as parcel, m.point as point, l.status as status, sum(m.quantity_base) as total', [self::UNASSIGNED])
            ->groupBy('parcel', 'point', 'status')
            ->get();

        $zero = $mass('0');
        /** @var array<int, int> $legs */
        $legs = $inTransit = $delivered = $cancelled = [];
        /** @var array<int, Quantity> $portNet */
        $portNet = $portDelivered = $destinationDelivered = [];
        $parcels = [];

        foreach ($counts as $row) {
            $parcel = (int) $row->parcel;
            $parcels[$parcel] = true;
            $count = (int) $row->c;
            $legs[$parcel] = ($legs[$parcel] ?? 0) + $count;
            $status = LegStatus::from((string) $row->status);
            if ($status === LegStatus::InTransit) {
                $inTransit[$parcel] = ($inTransit[$parcel] ?? 0) + $count;
            } elseif ($status === LegStatus::Delivered) {
                $delivered[$parcel] = ($delivered[$parcel] ?? 0) + $count;
            } elseif ($status === LegStatus::Cancelled) {
                $cancelled[$parcel] = ($cancelled[$parcel] ?? 0) + $count;
            }
        }

        foreach ($sums as $row) {
            $parcel = (int) $row->parcel;
            $parcels[$parcel] = true;
            $quantity = $mass((string) $row->total);
            $status = LegStatus::from((string) $row->status);
            $atPort = MeasurementPoint::from((string) $row->point) === MeasurementPoint::WeighbridgePort;

            if ($atPort && $status !== LegStatus::Cancelled) {
                $portNet[$parcel] = ($portNet[$parcel] ?? $zero)->plus($quantity);
            }
            if ($status !== LegStatus::Delivered) {
                continue;
            }
            if ($atPort) {
                $portDelivered[$parcel] = ($portDelivered[$parcel] ?? $zero)->plus($quantity);
            } else {
                $destinationDelivered[$parcel] = ($destinationDelivered[$parcel] ?? $zero)->plus($quantity);
            }
        }

        $buckets = [];
        foreach (array_keys($parcels) as $parcel) {
            $buckets[$parcel] = [
                'legs' => $legs[$parcel] ?? 0,
                'in_transit' => $inTransit[$parcel] ?? 0,
                'delivered' => $delivered[$parcel] ?? 0,
                'cancelled' => $cancelled[$parcel] ?? 0,
                'port_net' => $portNet[$parcel] ?? $zero,
                'port_net_delivered' => $portDelivered[$parcel] ?? $zero,
                'destination_net_delivered' => $destinationDelivered[$parcel] ?? $zero,
            ];
        }

        return $buckets;
    }

    /**
     * A vessel nothing has been weighed for yet — every figure at zero rather than absent.
     *
     * @return array{legs: int, in_transit: int, delivered: int, cancelled: int, port_net: Quantity, destination_net_delivered: Quantity, port_net_delivered: Quantity}
     */
    public function emptyBucket(): array
    {
        $zero = Quantity::fromStorage('0', Dimension::Mass);

        return [
            'legs' => 0, 'in_transit' => 0, 'delivered' => 0, 'cancelled' => 0,
            'port_net' => $zero, 'port_net_delivered' => $zero, 'destination_net_delivered' => $zero,
        ];
    }
}
