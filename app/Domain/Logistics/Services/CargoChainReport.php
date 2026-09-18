<?php

declare(strict_types=1);

namespace App\Domain\Logistics\Services;

use App\Domain\Logistics\ValueObjects\CargoChain;
use App\Domain\Logistics\ValueObjects\CargoChainLink;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Services\OperationVesselRegistry;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Domain\Reconciliation\Services\VesselFigureSelector;
use App\Models\Operation;
use App\Models\OperationVessel;

/**
 * Ship → truck → destination, per vessel. Each vessel's reference is her own paperwork, in the order
 * a shipping department would trust it: the bill of lading, then a draft survey at loading, then one
 * at discharge. Her trucks are the ones stamped with her parcel, so three ships on one sale each
 * keep their own tonnage and their own difference.
 */
final readonly class CargoChainReport
{
    /**
     * Figures that can stand in for a vessel's own quantity, strongest claim first.
     */
    private const array REFERENCE_KINDS = [
        VesselFigureKind::BillOfLading,
        VesselFigureKind::LoadDraftSurvey,
        VesselFigureKind::DischargeDraftSurvey,
    ];

    public function __construct(
        private TripSummary $trips,
        private VesselFigureSelector $figures,
        private OperationVesselRegistry $registry,
    ) {}

    public function for(Operation $operation): CargoChain
    {
        $buckets = $this->trips->perVessel($operation);
        $links = [];

        foreach ($this->registry->all($operation) as $parcel) {
            $links[] = $this->link($parcel, $buckets[$parcel->id] ?? null);
            unset($buckets[$parcel->id]);
        }

        // Trips nobody has assigned to a ship yet — shown, never dropped.
        if (isset($buckets[TripSummary::UNASSIGNED])) {
            $links[] = $this->unassigned($buckets[TripSummary::UNASSIGNED], count($links) + 1);
        }

        return new CargoChain($links, in_array($operation->status, [
            OperationStatus::Completed, OperationStatus::Reconciled, OperationStatus::Closed,
        ], true));
    }

    /**
     * @param  array{legs: int, in_transit: int, delivered: int, cancelled: int, port_net: Quantity, destination_net_delivered: Quantity, port_net_delivered: Quantity}|null  $bucket
     */
    private function link(OperationVessel $parcel, ?array $bucket): CargoChainLink
    {
        $bucket ??= $this->trips->emptyBucket();
        [$reference, $confidence, $kind] = $this->reference($parcel);

        return new CargoChainLink(
            parcelUlid: $parcel->ulid,
            vesselUlid: $parcel->loadMissing('vessel')->vessel->ulid,
            vesselName: $parcel->vessel->name,
            sequence: $parcel->sequence,
            reference: $reference,
            referenceConfidence: $confidence,
            referenceKind: $kind,
            portNet: $bucket['port_net'],
            portNetDelivered: $bucket['port_net_delivered'],
            destinationNetDelivered: $bucket['destination_net_delivered'],
            legs: $bucket['legs'] - $bucket['cancelled'],
            inTransit: $bucket['in_transit'],
            delivered: $bucket['delivered'],
        );
    }

    /**
     * @param  array{legs: int, in_transit: int, delivered: int, cancelled: int, port_net: Quantity, destination_net_delivered: Quantity, port_net_delivered: Quantity}  $bucket
     */
    private function unassigned(array $bucket, int $sequence): CargoChainLink
    {
        return new CargoChainLink(
            parcelUlid: null,
            vesselUlid: null,
            vesselName: null,
            sequence: $sequence,
            reference: null,
            referenceConfidence: DataConfidence::Missing,
            referenceKind: null,
            portNet: $bucket['port_net'],
            portNetDelivered: $bucket['port_net_delivered'],
            destinationNetDelivered: $bucket['destination_net_delivered'],
            legs: $bucket['legs'] - $bucket['cancelled'],
            inTransit: $bucket['in_transit'],
            delivered: $bucket['delivered'],
        );
    }

    /**
     * @return array{0: Quantity|null, 1: DataConfidence, 2: VesselFigureKind|null}
     */
    private function reference(OperationVessel $parcel): array
    {
        $figures = $this->figures->currentFor($parcel);
        $notes = [];

        foreach (self::REFERENCE_KINDS as $kind) {
            $figure = $this->figures->pick($figures, $kind, Dimension::Mass, $notes);
            if ($figure !== null) {
                return [$figure->quantity, $figure->confidence, $kind];
            }
        }

        return [null, DataConfidence::Missing, null];
    }
}
