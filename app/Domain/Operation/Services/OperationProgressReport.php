<?php

declare(strict_types=1);

namespace App\Domain\Operation\Services;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Laytime\Services\LaytimeWorkbench;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Logistics\Services\TripSummary;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\ValueObjects\OperationProgress;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotAvailable;
use App\Domain\Reconciliation\Exceptions\ReconciliationNotPossible;
use App\Domain\Reconciliation\Services\ReconciliationEngine;
use App\Domain\Reconciliation\Services\VesselFigureSelector;
use App\Domain\Reconciliation\ValueObjects\ReconciliationResult;
use App\Models\Anomaly;
use App\Models\CaseFile;
use App\Models\DischargeReport;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Deterministic operation progress from port weighbridge evidence (weight-measured cargo):
 *
 *   progress        = discharged / BL
 *   last 24 h       = port net weighed in the last 24 hours
 *   average per day = discharged / elapsed days since the first weighing (at least one hour)
 *   completion      = now + remaining / (last 24 h rate), only while discharging — an estimate
 */
final readonly class OperationProgressReport
{
    public function __construct(
        private TripSummary $trips,
        private ReconciliationEngine $engine,
        private VesselFigureSelector $figures,
        private LaytimeWorkbench $laytime,
        private OperationLogistics $logistics,
    ) {}

    public function for(Operation $operation, ?CarbonImmutable $now = null): OperationProgress
    {
        $now ??= CarbonImmutable::now('UTC');
        $operation->loadMissing(['commodity', 'contracts']);
        $summary = $this->trips->for($operation);

        $notes = [];
        $bl = $this->figures->pick($this->figures->current($operation), VesselFigureKind::BillOfLading, Dimension::Mass, $notes);
        $declared = $operation->blQuantity();
        [$reference, $referenceConfidence] = match (true) {
            $bl !== null => [$bl->quantity, $bl->confidence],
            $declared !== null && $declared->dimension === Dimension::Mass => [$declared, DataConfidence::Estimated],
            default => [null, DataConfidence::Missing],
        };

        $discharged = $summary['port_net'];
        $portWeighings = MeasurementEvent::query()->where('operation_id', $operation->id)->where('point', MeasurementPoint::WeighbridgePort)->whereNull('superseded_at')
            ->whereHas('leg', fn ($q) => $q->where('status', '!=', LegStatus::Cancelled));
        $dischargedConfidence = DataConfidence::weakest((clone $portWeighings)->distinct()->pluck('confidence')->map(fn ($c) => $c instanceof DataConfidence ? $c : DataConfidence::from((string) $c))->all());
        $last24 = Quantity::fromStorage((string) ((clone $portWeighings)->where('measured_at', '>', $now->subDay())->sum('quantity_base') ?: '0'), Dimension::Mass);
        $first = (clone $portWeighings)->min('measured_at');

        $progress = $reference !== null && $reference->base->isPositive()
            ? $discharged->base->multipliedBy(100)->dividedBy($reference->base, 1, RoundingMode::HalfUp)
            : null;
        $remaining = $reference !== null
            ? Quantity::fromStorage((string) BigDecimal::max($reference->base->minus($discharged->base), BigDecimal::zero()), Dimension::Mass)
            : null;

        $averagePerDay = null;
        $dischargedSource = $first !== null ? 'weighbridge' : 'none';

        // The port's own discharge reports count the whole ship, whoever trucks the cargo away; when there are
        // any they are the measure of the discharge, and our weighbridge stays the measure of our trucks.
        $reports = DischargeReport::query()->standing()->where('operation_id', $operation->id)->where('dimension', Dimension::Mass->value)
            ->orderBy('reported_at')->orderBy('id')->get(['id', 'operation_vessel_id', 'reported_at', 'dimension', 'cumulative_base', 'confidence']);
        if ($reports->isNotEmpty()) {
            $byVessel = $reports->groupBy(fn (DischargeReport $report): int => $report->operation_vessel_id ?? 0);
            // Cumulative discharge at an instant: each ship's last report at or before it, added up.
            $at = fn (CarbonImmutable $instant): BigDecimal => $byVessel->reduce(function (BigDecimal $carry, $rows) use ($instant): BigDecimal {
                $last = $rows->last(fn (DischargeReport $report): bool => $report->reported_at->lessThanOrEqualTo($instant));

                return $last instanceof DischargeReport ? $carry->plus($last->cumulative()->base) : $carry;
            }, BigDecimal::zero());

            $discharged = Quantity::fromStorage((string) $at($now), Dimension::Mass);
            $dischargedConfidence = DataConfidence::weakest($reports->pluck('confidence')->all());
            $last24 = Quantity::fromStorage((string) BigDecimal::max($discharged->base->minus($at($now->subDay())), BigDecimal::zero()), Dimension::Mass);
            $dischargedSource = 'discharge_report';

            $firstAt = $reports->first()->reported_at;
            $lastAt = $reports->last()->reported_at;
            $span = (int) $firstAt->diffInMinutes($lastAt);
            if ($span >= 60) {
                $gained = $at($lastAt)->minus($at($firstAt));
                $averagePerDay = Quantity::fromStorage((string) $gained->multipliedBy(1440)->dividedBy($span, 3, RoundingMode::HalfUp), Dimension::Mass);
            }
            $first = null; // the weighbridge window below does not apply
            $progress = $reference !== null && $reference->base->isPositive()
                ? $discharged->base->multipliedBy(100)->dividedBy($reference->base, 1, RoundingMode::HalfUp)
                : null;
            $remaining = $reference !== null
                ? Quantity::fromStorage((string) BigDecimal::max($reference->base->minus($discharged->base), BigDecimal::zero()), Dimension::Mass)
                : null;
        }

        if ($first !== null) {
            // Once the discharge is over the rate is measured to its last weighing, not to today: a finished
            // operation must not look slower every day that passes after it.
            $last = (clone $portWeighings)->max('measured_at');
            $finished = in_array($operation->status, [OperationStatus::Completed, OperationStatus::Reconciled, OperationStatus::Closed, OperationStatus::Cancelled], true);
            $until = $finished && $last !== null ? CarbonImmutable::parse((string) $last, 'UTC') : $now;
            $elapsedMinutes = max(60, (int) CarbonImmutable::parse((string) $first, 'UTC')->diffInMinutes($until));
            $averagePerDay = Quantity::fromStorage((string) $discharged->base->multipliedBy(1440)->dividedBy($elapsedMinutes, 3, RoundingMode::HalfUp), Dimension::Mass);
        }

        $completion = null;
        if ($operation->status === OperationStatus::Discharging && $remaining !== null && $last24->base->isPositive()) {
            $minutes = $remaining->base->multipliedBy(1440)->dividedBy($last24->base, 0, RoundingMode::Up)->toInt();
            $completion = $now->addMinutes($minutes);
        }

        $legsWithWeight = (clone $portWeighings)->count();

        $laytime = $this->laytime->for($operation);

        return new OperationProgress(
            reference: $reference,
            referenceConfidence: $referenceConfidence,
            discharged: $discharged,
            dischargedConfidence: $dischargedConfidence,
            progressPct: $progress,
            remaining: $remaining,
            last24Hours: $last24,
            averagePerDay: $averagePerDay,
            requiredPerDay: $this->requiredRate($operation),
            estimatedCompletion: $completion,
            legs: $summary['legs'] - $summary['cancelled'],
            inTransit: $summary['in_transit'],
            delivered: $summary['delivered'],
            activeVehicles24Hours: $operation->transportLegs()->where('status', '!=', LegStatus::Cancelled)->where('departed_at', '>', $now->subDay())->distinct()->count('vehicle_identifier'),
            averagePayload: $legsWithWeight > 0 ? Quantity::fromStorage((string) $discharged->base->dividedBy($legsWithWeight, 3, RoundingMode::HalfUp), Dimension::Mass) : null,
            reconciliation: $this->reconciliation($operation),
            activeExceptions: Anomaly::query()->where('operation_id', $operation->id)->active()->toBase()->selectRaw('severity, count(*) as c')->groupBy('severity')->pluck('c', 'severity')->map(fn ($c) => (int) $c)->all(),
            openCases: CaseFile::query()->where('operation_id', $operation->id)->whereNotIn('status', [CaseStatus::Recovered, CaseStatus::WrittenOff])->count(),
            laytime: $laytime['result'],
            laytimeReceivable: $laytime['loaded']?->contract->contract_type === ContractType::Sales,
            dischargedSource: $dischargedSource,
            logistics: $this->logistics->for($operation),
        );
    }

    private function requiredRate(Operation $operation): ?Quantity
    {
        foreach ($operation->contracts as $contract) {
            $unit = UnitOfMeasure::tryFrom((string) $contract->discharge_rate_unit);
            if ($contract->discharge_rate_base !== null && $unit !== null && $unit->dimension() === Dimension::Mass) {
                return Quantity::fromStorage($contract->discharge_rate_base, Dimension::Mass);
            }
        }

        return null;
    }

    private function reconciliation(Operation $operation): ?ReconciliationResult
    {
        try {
            return $this->engine->reconcile($operation);
        } catch (ReconciliationNotPossible|ReconciliationNotAvailable) {
            return null;
        }
    }
}
