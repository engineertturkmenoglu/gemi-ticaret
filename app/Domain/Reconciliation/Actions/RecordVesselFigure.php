<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\DTOs\VesselFigureData;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reconciliation\Exceptions\InvalidVesselFigure;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\OperationVessel;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Records a vessel-level quantity figure (BL, draft survey, ship's figure) as a measurement event, or
 * corrects one: a correction is a new figure that supersedes the old one with a reason, both kept.
 */
final readonly class RecordVesselFigure
{
    private const int FUTURE_TOLERANCE_MINUTES = 30;

    public function __construct(
        private ConnectionInterface $db,
        private AuditLogger $audit,
    ) {}

    public function __invoke(User $actor, Operation $operation, VesselFigureData $data, ?MeasurementEvent $replaces = null, ?string $reason = null): MeasurementEvent
    {
        $this->assertValid($operation, $data);
        $parcel = $this->vessel($operation, $data->operationVessel);

        if ($replaces !== null && mb_strlen(trim((string) $reason)) < 5) {
            throw new InvalidVesselFigure('reason', 'trips.errors.reason_required');
        }

        return $this->db->transaction(function () use ($actor, $operation, $data, $replaces, $reason, $parcel): MeasurementEvent {
            $locked = null;
            if ($replaces !== null) {
                $locked = MeasurementEvent::query()->whereKey($replaces->id)->lockForUpdate()->firstOrFail();
                $kind = VesselFigureKind::fromMeasurement($locked->point, $locked->method, $locked->port_side);
                if ($locked->superseded_at !== null || $locked->transport_leg_id !== null || $locked->operation_id !== $operation->id || $kind !== $data->kind) {
                    throw new InvalidVesselFigure('measurement', 'trips.errors.already_superseded');
                }
                // A correction stays with the ship it was measured on.
                if ($locked->operation_vessel_id !== $parcel?->id) {
                    throw new InvalidVesselFigure('vessel', 'quantities.errors.vessel_mismatch');
                }
            }

            $quantity = Quantity::of($data->quantity, $data->unit);
            $figure = new MeasurementEvent;
            $figure->forceFill([
                'operation_id' => $operation->id,
                'operation_vessel_id' => $parcel?->id,
                'port_side' => $data->kind->side(),
                'point' => $data->kind->point(),
                'method' => $data->kind->method(),
                'dimension' => $quantity->dimension,
                'quantity_base' => $quantity->toStorage(),
                'original_value' => $data->quantity,
                'original_unit' => $data->unit->value,
                'moisture_pct' => $data->moisturePct,
                'damaged_base' => $data->damaged !== null ? BigDecimal::of($data->damaged)->toScale(3)->toString() : null,
                'confidence' => $data->confidence,
                'measured_at' => $data->measuredAt,
                'ticket_number' => $data->reference,
                'source_document_id' => $data->sourceDocument?->id,
                'surveyor_id' => $data->surveyor?->id,
                'notes' => $data->notes,
                'recorded_by_user_id' => $actor->id,
            ])->save();

            if ($locked !== null) {
                MeasurementEvent::withoutGenericAudit(fn () => $locked->forceFill([
                    'superseded_by_id' => $figure->id,
                    'superseded_at' => CarbonImmutable::now('UTC'),
                    'supersede_reason' => trim((string) $reason),
                ])->save());

                $this->audit->record(AuditEvent::MeasurementSuperseded, $locked,
                    ['quantity_base' => $locked->quantity_base, 'moisture_pct' => $locked->moisture_pct, 'damaged_base' => $locked->damaged_base],
                    ['quantity_base' => $figure->quantity_base, 'moisture_pct' => $figure->moisture_pct, 'damaged_base' => $figure->damaged_base],
                    metadata: ['replacement' => $figure->ulid, 'kind' => $data->kind->value], reason: trim((string) $reason), actor: $actor);
            }

            return $figure;
        });
    }

    /**
     * Whose figure this is. With one vessel on the operation it can only be hers; with three, a
     * bill of lading that names no ship cannot be reconciled against her trucks.
     */
    private function vessel(Operation $operation, ?OperationVessel $given): ?OperationVessel
    {
        if ($given !== null) {
            if ($given->operation_id !== $operation->id) {
                throw new InvalidVesselFigure('vessel', 'quantities.errors.vessel_not_on_operation');
            }

            return $given;
        }

        $parcels = $operation->operationVessels()->orderBy('sequence')->get();
        if ($parcels->count() > 1) {
            throw new InvalidVesselFigure('vessel', 'quantities.errors.vessel_required');
        }

        return $parcels->first();
    }

    private function assertValid(Operation $operation, VesselFigureData $data): void
    {
        $commodity = $operation->loadMissing('commodity')->commodity;

        if (! in_array($data->unit->dimension(), $commodity->measuredDimensions(), true)
            || ($data->kind->requiredDimension() !== null && $data->unit->dimension() !== $data->kind->requiredDimension())) {
            throw new InvalidVesselFigure('unit', 'operations.errors.quantity_dimension');
        }
        if ($data->damaged !== null) {
            $damaged = BigDecimal::of($data->damaged);
            if (! $data->kind->isTally()) {
                throw new InvalidVesselFigure('damaged', 'quantities.errors.damaged_only_tally');
            }
            if ($damaged->isNegative() || $damaged->getFractionalPart()->isZero() === false || $damaged->isGreaterThan(BigDecimal::of($data->quantity))) {
                throw new InvalidVesselFigure('damaged', 'quantities.errors.damaged_range');
            }
        }
        if (! BigDecimal::of($data->quantity)->isPositive()) {
            throw new InvalidVesselFigure('quantity', 'quantities.errors.positive');
        }
        if ($data->unit->dimension() === Dimension::Count && BigDecimal::of($data->quantity)->getFractionalPart()->isZero() === false) {
            throw new InvalidVesselFigure('quantity', 'quantities.errors.whole_units');
        }
        if ($data->measuredAt->greaterThan(CarbonImmutable::now('UTC')->addMinutes(self::FUTURE_TOLERANCE_MINUTES))) {
            throw new InvalidVesselFigure('measured_at', 'trips.errors.future');
        }
        if (! in_array($data->confidence, VesselFigureKind::allowedConfidence(), true)) {
            throw new InvalidVesselFigure('confidence', 'quantities.errors.confidence');
        }

        if ($data->moisturePct !== null) {
            if (! $commodity->moisture_governed || $data->unit->dimension() !== Dimension::Mass) {
                throw new InvalidVesselFigure('moisture_pct', 'quantities.errors.moisture_not_governed');
            }
            $moisture = BigDecimal::of($data->moisturePct);
            if ($moisture->isNegative() || $moisture->isGreaterThanOrEqualTo(100)) {
                throw new InvalidVesselFigure('moisture_pct', 'quantities.errors.moisture_range');
            }
        }

        if ($data->surveyor !== null && ! in_array(CounterpartyType::Surveyor, $data->surveyor->loadMissing('typeAssignments')->types(), true)) {
            throw new InvalidVesselFigure('surveyor', 'quantities.errors.not_a_surveyor');
        }

        if ($data->sourceDocument !== null && ($data->sourceDocument->documentable_type !== $operation->getMorphClass() || $data->sourceDocument->documentable_id !== $operation->id)) {
            throw new InvalidVesselFigure('source_document', 'quantities.errors.document_not_in_operation');
        }
    }
}
