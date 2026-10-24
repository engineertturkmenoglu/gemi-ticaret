<?php

declare(strict_types=1);

namespace App\Domain\Operation\Actions;

use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Operation\DTOs\DischargeReportData;
use App\Domain\Operation\Exceptions\InvalidDischargeReport;
use App\Models\DischargeReport;
use App\Models\Operation;
use App\Models\OperationVessel;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Records the port's report of how much has been discharged so far. The figure is cumulative, so it may never fall
 * below an earlier report for the same ship, nor rise above a later one; a report dated in the future is refused.
 * The generic audit records the new row inside the same transaction.
 */
final readonly class RecordDischargeReport
{
    private const int FUTURE_TOLERANCE_MINUTES = 30;

    public function __construct(private ConnectionInterface $db) {}

    public function __invoke(User $actor, Operation $operation, DischargeReportData $data): DischargeReport
    {
        $commodity = $operation->loadMissing('commodity')->commodity;
        if ($data->unit->dimension() !== $commodity->primary_measure->dimension()) {
            throw new InvalidDischargeReport('unit', 'operations.errors.quantity_dimension');
        }
        if (! BigDecimal::of($data->cumulative)->isPositive()) {
            throw new InvalidDischargeReport('cumulative', 'quantities.errors.positive');
        }
        if ($data->reportedAt->greaterThan(CarbonImmutable::now('UTC')->addMinutes(self::FUTURE_TOLERANCE_MINUTES))) {
            throw new InvalidDischargeReport('reported_at', 'quantities.reports.errors.future');
        }
        $parcel = $this->vessel($operation, $data->operationVessel);
        $quantity = Quantity::of($data->cumulative, $data->unit);

        return $this->db->transaction(function () use ($actor, $operation, $data, $parcel, $quantity): DischargeReport {
            // Serialise reports per operation so two clerks cannot slip contradicting totals in side by side.
            Operation::query()->whereKey($operation->id)->lockForUpdate()->first();
            $series = DischargeReport::query()->standing()->where('operation_id', $operation->id)
                ->where('operation_vessel_id', $parcel?->id);

            $before = (clone $series)->where('reported_at', '<=', $data->reportedAt)->orderByDesc('reported_at')->first();
            $after = (clone $series)->where('reported_at', '>', $data->reportedAt)->orderBy('reported_at')->first();
            if ($before !== null && $quantity->base->isLessThan($before->cumulative()->base)) {
                throw new InvalidDischargeReport('cumulative', 'quantities.reports.errors.below_previous');
            }
            if ($after !== null && $quantity->base->isGreaterThan($after->cumulative()->base)) {
                throw new InvalidDischargeReport('cumulative', 'quantities.reports.errors.above_next');
            }

            $report = new DischargeReport;
            $report->forceFill([
                'operation_id' => $operation->id,
                'operation_vessel_id' => $parcel?->id,
                'reported_at' => $data->reportedAt,
                'dimension' => $quantity->dimension,
                'cumulative_base' => $quantity->toStorage(),
                'original_value' => $data->cumulative,
                'original_unit' => $data->unit->value,
                'source' => $data->source,
                'confidence' => $data->source->confidence(),
                'source_document_id' => $data->sourceDocument?->id,
                'remarks' => $data->remarks,
                'recorded_by_user_id' => $actor->id,
            ])->save();

            return $report;
        });
    }

    /**
     * With one ship on the operation the report is hers; with several it must say whose discharge it counts.
     */
    private function vessel(Operation $operation, ?OperationVessel $given): ?OperationVessel
    {
        if ($given !== null) {
            if ($given->operation_id !== $operation->id) {
                throw new InvalidDischargeReport('vessel', 'quantities.errors.vessel_not_on_operation');
            }

            return $given;
        }

        $parcels = $operation->operationVessels()->orderBy('sequence')->get();
        if ($parcels->count() > 1) {
            throw new InvalidDischargeReport('vessel', 'quantities.errors.vessel_required');
        }

        return $parcels->first();
    }
}
