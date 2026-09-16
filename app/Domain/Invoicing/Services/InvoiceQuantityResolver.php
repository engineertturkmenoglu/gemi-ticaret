<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\Services;

use App\Domain\Invoicing\Enums\InvoiceStage;
use App\Domain\Logistics\Services\TripSummary;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reconciliation\Services\VesselFigureSelector;
use App\Models\Operation;

/**
 * The quantity an invoice is based on: the bill of lading for a provisional invoice, the outturn for a final one
 * (discharge draft survey, else discharge tally, else the port weighbridge total), always with the basis recorded.
 */
final readonly class InvoiceQuantityResolver
{
    public function __construct(
        private VesselFigureSelector $figures,
        private TripSummary $trips,
    ) {}

    /**
     * @return array{quantity: Quantity, basis: string}|null
     */
    public function for(Operation $operation, InvoiceStage $stage): ?array
    {
        $operation->loadMissing('commodity');
        $dimension = $operation->commodity->primary_measure->dimension();
        $notes = [];
        $figures = $this->figures->current($operation);

        $bl = $this->figures->pick($figures, VesselFigureKind::BillOfLading, $dimension, $notes)?->quantity;
        $declared = $operation->blQuantity();
        $blQuantity = $bl ?? ($declared !== null && $declared->dimension === $dimension ? $declared : null);

        if ($stage === InvoiceStage::Provisional) {
            return $blQuantity !== null ? ['quantity' => $blQuantity, 'basis' => $bl !== null ? 'bl_figure' : 'operation_bl'] : null;
        }

        $survey = $this->figures->pick($figures, VesselFigureKind::DischargeDraftSurvey, $dimension, $notes)?->quantity;
        if ($survey !== null) {
            return ['quantity' => $survey, 'basis' => 'discharge_draft_survey'];
        }

        $tally = $this->figures->pick($figures, VesselFigureKind::DischargeTally, $dimension, $notes)?->quantity;
        if ($tally !== null) {
            return ['quantity' => $tally, 'basis' => 'discharge_tally'];
        }

        if ($dimension === Dimension::Mass) {
            $weighbridge = $this->trips->for($operation)['port_net'];
            if ($weighbridge->base->isPositive()) {
                return ['quantity' => $weighbridge, 'basis' => 'weighbridge_total'];
            }
        }

        return $blQuantity !== null ? ['quantity' => $blQuantity, 'basis' => $bl !== null ? 'bl_figure' : 'operation_bl'] : null;
    }
}
