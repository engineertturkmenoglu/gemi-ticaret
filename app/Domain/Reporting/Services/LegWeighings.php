<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Anomaly\Enums\AnomalyRule;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;

/**
 * One row per trip: who carried it, when it left, and its current port and destination weighbridge nets
 * (superseded readings left out, mass only). The same evidence the trip list and the reconciliation read,
 * shaped so an analysis can group it in SQL instead of loading thousands of trips.
 *
 * Read with the query builder, so the tenant is applied here explicitly, never assumed.
 */
final readonly class LegWeighings
{
    public function __construct(private ConnectionInterface $db) {}

    public function query(int $companyId, ?CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $this->db->table('transport_legs as l')
            ->join('measurement_events as m', function ($join) use ($companyId): void {
                $join->on('m.transport_leg_id', '=', 'l.id')
                    ->where('m.company_id', $companyId)
                    ->whereNull('m.superseded_at')
                    ->where('m.dimension', Dimension::Mass->value)
                    ->whereIn('m.point', [MeasurementPoint::WeighbridgePort->value, MeasurementPoint::WeighbridgeDestination->value]);
            })
            ->where('l.company_id', $companyId)
            ->where('l.status', '!=', LegStatus::Cancelled->value)
            ->whereNotNull('l.departed_at')
            ->when($from, fn (Builder $q, CarbonImmutable $start) => $q->where('l.departed_at', '>=', $start))
            ->where('l.departed_at', '<', $to)
            ->groupBy('l.id', 'l.carrier_id', 'l.operation_id', 'l.departed_at', 'l.status', 'l.destination')
            ->select(['l.id', 'l.carrier_id', 'l.operation_id', 'l.departed_at', 'l.status', 'l.destination'])
            ->selectRaw('sum(case when m.point = ? then m.quantity_base end) as port_base', [MeasurementPoint::WeighbridgePort->value])
            ->selectRaw('sum(case when m.point = ? then m.quantity_base end) as dest_base', [MeasurementPoint::WeighbridgeDestination->value]);
    }

    /**
     * The same rows, kept to delivered trips that carry both weighings: the ones a transit loss is measured on.
     */
    public function delivered(int $companyId, ?CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return $this->db->table($this->query($companyId, $from, $to), 'w')
            ->where('w.status', LegStatus::Delivered->value)
            ->whereNotNull('w.port_base')
            ->whereNotNull('w.dest_base');
    }

    /**
     * Trips whose weighbridge difference was found beyond the leg tolerance — the anomaly engine's own
     * verdict, whatever was decided about it afterwards.
     */
    public function beyondTolerance(int $companyId): Builder
    {
        return $this->db->table('anomalies')
            ->where('company_id', $companyId)
            ->where('subject_type', 'transport_leg')
            ->whereIn('rule', [AnomalyRule::LegShortage->value, AnomalyRule::LegGain->value])
            ->select('subject_id')
            ->distinct();
    }
}
