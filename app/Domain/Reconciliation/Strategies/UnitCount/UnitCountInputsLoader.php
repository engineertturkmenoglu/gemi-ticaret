<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\UnitCount;

use App\Domain\Cargo\Enums\ToleranceScope;
use App\Domain\Cargo\Services\ToleranceProfileResolver;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reconciliation\Services\ContractPriceResolver;
use App\Domain\Reconciliation\Services\VesselFigureSelector;
use App\Domain\Reconciliation\Strategies\BulkWeight\FigureInput;
use App\Domain\Reconciliation\ValueObjects\EvidenceReference;
use App\Models\Operation;

final readonly class UnitCountInputsLoader
{
    public function __construct(
        private ToleranceProfileResolver $profiles,
        private VesselFigureSelector $figures,
        private ContractPriceResolver $prices,
    ) {}

    public function load(Operation $operation): UnitCountInputs
    {
        $operation->loadMissing(['commodity', 'loadPort', 'dischargePort']);
        $notes = [];
        $figures = $this->figures->current($operation);

        $bl = $this->figures->pick($figures, VesselFigureKind::BillOfLading, Dimension::Count, $notes);
        if ($bl === null && ($declared = $operation->blQuantity()) !== null && $declared->dimension === Dimension::Count) {
            $bl = new FigureInput($declared, DataConfidence::Estimated, null, [new EvidenceReference('operation', $operation->ulid)]);
            $notes[] = 'bill_of_lading_from_operation';
        }

        // Secondary weight check: BL weight against the discharge draft survey, else the ship's figure.
        $outturnWeight = $this->figures->pick($figures, VesselFigureKind::DischargeDraftSurvey, Dimension::Mass, $notes)
            ?? $this->figures->pick($figures, VesselFigureKind::ShipFigureDischarge, Dimension::Mass, $notes);

        return new UnitCountInputs(
            billOfLading: $bl,
            loadTally: $this->figures->pick($figures, VesselFigureKind::LoadTally, Dimension::Count, $notes),
            dischargeTally: $this->figures->pick($figures, VesselFigureKind::DischargeTally, Dimension::Count, $notes),
            billOfLadingWeight: $this->figures->pick($figures, VesselFigureKind::BillOfLading, Dimension::Mass, $notes),
            outturnWeight: $outturnWeight,
            operationTolerance: $this->profiles->resolve(ToleranceScope::Operation, $operation->commodity, $operation->loadPort, $operation->dischargePort),
            unitPrice: $this->prices->resolve($operation, Dimension::Count, $notes),
            notes: $notes,
        );
    }
}
