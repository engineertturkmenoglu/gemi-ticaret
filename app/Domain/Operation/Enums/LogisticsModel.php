<?php

declare(strict_types=1);

namespace App\Domain\Operation\Enums;

/**
 * How an operation's cargo leaves the discharge port, from the sales contracts linked to it: all of it on our
 * trucks, all of it collected by the buyers, or some of each.
 */
enum LogisticsModel: string
{
    case Ours = 'ours';
    case Buyer = 'buyer';
    case Mixed = 'mixed';

    public function label(): string
    {
        return __('operations.logistics.models.'.$this->value);
    }

    public function description(): string
    {
        return __('operations.logistics.descriptions.'.$this->value);
    }

    /**
     * Whether our own trucks carry any of this cargo — and so whether trips, transit loss and inland cost apply.
     */
    public function hasOurTrucks(): bool
    {
        return $this !== self::Buyer;
    }
}
