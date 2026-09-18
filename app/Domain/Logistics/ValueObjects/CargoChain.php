<?php

declare(strict_types=1);

namespace App\Domain\Logistics\ValueObjects;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;

/**
 * The cargo chain of an operation, vessel by vessel. The rows always add up to the operation's own
 * trip totals — a trip that names no ship is a row here too, not a rounding difference.
 */
final readonly class CargoChain
{
    /**
     * @param  list<CargoChainLink>  $links
     * @param  bool  $final  the discharge is over, so a shortfall is a shortfall and not just progress
     */
    public function __construct(public array $links, public bool $final = false) {}

    public function isEmpty(): bool
    {
        return $this->links === [];
    }

    /**
     * More than one ship feeding the same operation — the case that makes picking a vessel per trip
     * compulsory rather than convenient.
     */
    public function hasSeveralVessels(): bool
    {
        return count(array_filter($this->links, fn (CargoChainLink $link) => ! $link->isUnassigned())) > 1;
    }

    public function hasUnassigned(): bool
    {
        return array_filter($this->links, fn (CargoChainLink $link) => $link->isUnassigned()) !== [];
    }

    public function reference(): ?Quantity
    {
        $total = null;
        foreach ($this->links as $link) {
            if ($link->reference === null) {
                continue;
            }
            $total = $total === null ? $link->reference : $total->plus($link->reference);
        }

        return $total;
    }

    public function portNet(): Quantity
    {
        return $this->sum(fn (CargoChainLink $link) => $link->portNet);
    }

    public function portNetDelivered(): Quantity
    {
        return $this->sum(fn (CargoChainLink $link) => $link->portNetDelivered);
    }

    public function destinationNetDelivered(): Quantity
    {
        return $this->sum(fn (CargoChainLink $link) => $link->destinationNetDelivered);
    }

    public function truckToSite(): Quantity
    {
        return $this->destinationNetDelivered()->minus($this->portNetDelivered());
    }

    public function legs(): int
    {
        return array_sum(array_map(fn (CargoChainLink $link) => $link->legs, $this->links));
    }

    /**
     * @param  callable(CargoChainLink): Quantity  $value
     */
    private function sum(callable $value): Quantity
    {
        $total = Quantity::fromStorage('0', Dimension::Mass);
        foreach ($this->links as $link) {
            $total = $total->plus($value($link));
        }

        return $total;
    }
}
