<?php

declare(strict_types=1);

namespace App\Domain\Logistics\ValueObjects;

use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * One vessel's cargo chain on an operation: what her papers say she carried, what her trucks took
 * out of the port, and what arrived at the destination — with the two differences between them.
 *
 * A link with no parcel is the honest bucket for trips recorded before anybody said which ship
 * they came off; it keeps the split adding up to the operation's own totals.
 */
final readonly class CargoChainLink
{
    public function __construct(
        public ?string $parcelUlid,
        public ?string $vesselUlid,
        public ?string $vesselName,
        public int $sequence,
        public ?Quantity $reference,
        public DataConfidence $referenceConfidence,
        public ?VesselFigureKind $referenceKind,
        public Quantity $portNet,
        public Quantity $portNetDelivered,
        public Quantity $destinationNetDelivered,
        public int $legs,
        public int $inTransit,
        public int $delivered,
    ) {}

    public function isUnassigned(): bool
    {
        return $this->parcelUlid === null;
    }

    /**
     * Ship → truck: what the trucks weighed out against what the ship's papers say. Negative means
     * less went on the trucks than the ship was credited with.
     */
    public function shipToTruck(): ?Quantity
    {
        return $this->reference !== null ? $this->portNet->minus($this->reference) : null;
    }

    /**
     * Truck → destination, over delivered trips only: an in-transit truck has no arrival weight yet
     * and would otherwise read as a total loss.
     */
    public function truckToSite(): Quantity
    {
        return $this->destinationNetDelivered->minus($this->portNetDelivered);
    }

    /**
     * How much of her parcel is ashore. While a ship is still discharging this is the figure that
     * means something; the difference only becomes a difference once she is finished.
     */
    public function dischargedPct(): ?BigDecimal
    {
        return $this->reference !== null && $this->reference->base->isPositive()
            ? $this->portNet->base->multipliedBy(100)->dividedBy($this->reference->base, 1, RoundingMode::HalfUp)
            : null;
    }

    public function shipToTruckPct(): ?BigDecimal
    {
        return $this->reference !== null && $this->reference->base->isPositive() && $this->shipToTruck() instanceof Quantity
            ? $this->shipToTruck()->base->multipliedBy(100)->dividedBy($this->reference->base, 2, RoundingMode::HalfUp)
            : null;
    }

    public function truckToSitePct(): ?BigDecimal
    {
        return $this->portNetDelivered->base->isPositive()
            ? $this->truckToSite()->base->multipliedBy(100)->dividedBy($this->portNetDelivered->base, 2, RoundingMode::HalfUp)
            : null;
    }

    public function hasShortage(): bool
    {
        return $this->truckToSite()->base->isNegative() || ($this->shipToTruck()?->base->isNegative() ?? false);
    }
}
