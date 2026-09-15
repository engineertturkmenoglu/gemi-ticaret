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
}
