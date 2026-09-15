<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\BulkWeight;

use App\Domain\Cargo\Enums\ToleranceScope;
use App\Domain\Cargo\Services\ToleranceProfileResolver;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reconciliation\Services\ContractPriceResolver;
use App\Domain\Reconciliation\Services\VesselFigureSelector;
use App\Domain\Reconciliation\ValueObjects\EvidenceReference;
use App\Models\Operation;
use App\Models\TransportLeg;

/**
 * Reads the current (non-superseded) evidence of an operation for BulkWeightCalculator. Runs inside
 * the tenant context, so every query is company-scoped.
 */
final readonly class BulkWeightInputsLoader
{
    public function __construct(
        private ToleranceProfileResolver $profiles,
        private VesselFigureSelector $figures,
        private ContractPriceResolver $prices,
    ) {}

    public function load(Operation $operation): BulkWeightInputs
    {
        $operation->loadMissing(['commodity', 'loadPort', 'dischargePort']);
        $notes = [];
        $figures = $this->figures->current($operation);
        $pick = function (VesselFigureKind $kind) use ($figures, &$notes): ?FigureInput {
            return $this->figures->pick($figures, $kind, Dimension::Mass, $notes);
        };

        $bl = $pick(VesselFigureKind::BillOfLading);
        if ($bl === null && ($declared = $operation->blQuantity()) !== null && $declared->dimension === Dimension::Mass) {
            // The planning BL on the operation, without a recorded figure: usable, but not evidence.
            $bl = new FigureInput($declared, DataConfidence::Estimated, null, [new EvidenceReference('operation', $operation->ulid)]);
            $notes[] = 'bill_of_lading_from_operation';
        }

        return new BulkWeightInputs(
            moistureGoverned: $operation->commodity->moisture_governed,
            dischargeComplete: in_array($operation->status, [OperationStatus::Completed, OperationStatus::Closed], true),
            billOfLading: $bl,
            loadSurvey: $pick(VesselFigureKind::LoadDraftSurvey),
            dischargeSurvey: $pick(VesselFigureKind::DischargeDraftSurvey),
            shipFigureLoad: $pick(VesselFigureKind::ShipFigureLoad),
            shipFigureDischarge: $pick(VesselFigureKind::ShipFigureDischarge),
            legs: $this->legs($operation),
            operationTolerance: $this->profiles->resolve(ToleranceScope::Operation, $operation->commodity, $operation->loadPort, $operation->dischargePort),
            legTolerance: $this->profiles->resolve(ToleranceScope::Leg, $operation->commodity, $operation->loadPort, $operation->dischargePort),
            unitPrice: $this->prices->resolve($operation, Dimension::Mass, $notes),
            notes: $notes,
        );
    }

    /**
     * @return list<LegInput>
     */
    private function legs(Operation $operation): array
    {
        $legs = [];
        $operation->transportLegs()->where('status', '!=', LegStatus::Cancelled)
            ->with(['measurements' => fn ($q) => $q->whereNull('superseded_at')->whereIn('point', [MeasurementPoint::WeighbridgePort, MeasurementPoint::WeighbridgeDestination])])
            ->orderBy('sequence')
            ->chunk(500, function ($chunk) use (&$legs): void {
                /** @var TransportLeg $leg */
                foreach ($chunk as $leg) {
                    $port = $leg->measurementAt(MeasurementPoint::WeighbridgePort);
                    if ($port === null) {
                        continue;
                    }
                    $destination = $leg->status === LegStatus::Delivered ? $leg->measurementAt(MeasurementPoint::WeighbridgeDestination) : null;
                    $legs[] = new LegInput(new EvidenceReference('transport_leg', $leg->ulid), $leg->sequence, (string) $leg->vehicle_display,
                        $port->quantity(), $port->confidence, $destination?->quantity(), $destination?->confidence);
                }
            });

        return $legs;
    }
}
