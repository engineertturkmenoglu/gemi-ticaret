<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\BulkWeight;

use App\Domain\Cargo\Enums\ToleranceScope;
use App\Domain\Cargo\Services\ToleranceProfileResolver;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reconciliation\ValueObjects\EvidenceReference;
use App\Models\Contract;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Models\TransportLeg;
use Illuminate\Support\Collection;

/**
 * Reads the current (non-superseded) evidence of an operation for BulkWeightCalculator. Runs inside
 * the tenant context, so every query is company-scoped.
 */
final readonly class BulkWeightInputsLoader
{
    public function __construct(private ToleranceProfileResolver $profiles) {}

    public function load(Operation $operation): BulkWeightInputs
    {
        $operation->loadMissing(['commodity', 'loadPort', 'dischargePort']);
        $notes = [];

        /** @var Collection<int, MeasurementEvent> $figures */
        $figures = $operation->measurements()->whereNull('transport_leg_id')->whereNull('superseded_at')
            ->whereIn('point', [MeasurementPoint::Origin, MeasurementPoint::DraftSurvey, MeasurementPoint::ShipFigure])
            ->where('dimension', Dimension::Mass)
            ->orderBy('measured_at')->orderBy('id')->get();

        $bl = $this->pick($figures, VesselFigureKind::BillOfLading, $notes);
        if ($bl === null && ($declared = $operation->blQuantity()) !== null && $declared->dimension === Dimension::Mass) {
            // The planning BL on the operation, without a recorded figure: usable, but not evidence.
            $bl = new FigureInput($declared, DataConfidence::Estimated, null, [new EvidenceReference('operation', $operation->ulid)]);
            $notes[] = 'bill_of_lading_from_operation';
        }

        return new BulkWeightInputs(
            moistureGoverned: $operation->commodity->moisture_governed,
            dischargeComplete: in_array($operation->status, [OperationStatus::Completed, OperationStatus::Closed], true),
            billOfLading: $bl,
            loadSurvey: $this->pick($figures, VesselFigureKind::LoadDraftSurvey, $notes),
            dischargeSurvey: $this->pick($figures, VesselFigureKind::DischargeDraftSurvey, $notes),
            shipFigureLoad: $this->pick($figures, VesselFigureKind::ShipFigureLoad, $notes),
            shipFigureDischarge: $this->pick($figures, VesselFigureKind::ShipFigureDischarge, $notes),
            legs: $this->legs($operation),
            operationTolerance: $this->profiles->resolve(ToleranceScope::Operation, $operation->commodity, $operation->loadPort, $operation->dischargePort),
            legTolerance: $this->profiles->resolve(ToleranceScope::Leg, $operation->commodity, $operation->loadPort, $operation->dischargePort),
            unitPrice: $this->price($operation, $notes),
            notes: $notes,
        );
    }

    /**
     * Several current figures of one kind: surveyor-confirmed beats others, then the latest.
     *
     * @param  Collection<int, MeasurementEvent>  $figures
     * @param  list<string>  $notes
     */
    private function pick(Collection $figures, VesselFigureKind $kind, array &$notes): ?FigureInput
    {
        $matching = $figures->filter(fn (MeasurementEvent $m) => VesselFigureKind::fromMeasurement($m->point, $m->method, $m->port_side) === $kind)->values();
        if ($matching->isEmpty()) {
            return null;
        }
        if ($matching->count() > 1) {
            $notes[] = 'several_figures_'.$kind->value;
        }

        /** @var MeasurementEvent $chosen */
        $chosen = $matching->sortBy([
            fn (MeasurementEvent $a, MeasurementEvent $b) => $a->confidence->rank() <=> $b->confidence->rank(),
            fn (MeasurementEvent $a, MeasurementEvent $b) => $b->measured_at->getTimestamp() <=> $a->measured_at->getTimestamp(),
        ])->first();

        return new FigureInput($chosen->quantity(), $chosen->confidence, $chosen->moisture_pct, [new EvidenceReference('measurement_event', $chosen->ulid)]);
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

    /**
     * Valuation price: the operation's purchase contract (cost of goods lost), else its sales contract.
     *
     * @param  list<string>  $notes
     */
    private function price(Operation $operation, array &$notes): ?UnitPrice
    {
        $contracts = $operation->contracts()->whereIn('contract_type', [ContractType::Purchase, ContractType::Sales])
            ->where('status', '!=', ContractStatus::Terminated)->get()
            ->sortBy(fn (Contract $c) => $c->contract_type === ContractType::Purchase ? 0 : 1);

        $formulaOnly = false;
        foreach ($contracts as $contract) {
            $unit = UnitOfMeasure::tryFrom((string) $contract->price_unit);
            $price = $contract->unitPrice();
            if ($contract->price_basis === PriceBasis::Fixed && $price !== null && $unit !== null && $unit->dimension() === Dimension::Mass) {
                if ($contract->contract_type === ContractType::Sales) {
                    $notes[] = 'valued_at_sales_price';
                }

                return new UnitPrice($price, $unit, new EvidenceSource('contract', $contract->ulid, $contract->reference));
            }
            $formulaOnly = $formulaOnly || $contract->price_basis === PriceBasis::Formula;
        }

        if ($formulaOnly) {
            $notes[] = 'formula_price_not_valued';
        }

        return null;
    }
}
