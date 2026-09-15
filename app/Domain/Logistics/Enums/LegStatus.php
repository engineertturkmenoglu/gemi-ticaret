<?php

declare(strict_types=1);

namespace App\Domain\Logistics\Enums;

enum LegStatus: string
{
    /** Registered but not yet measured out. */
    case Planned = 'planned';
    /** Load measurement recorded; cargo on its way. */
    case InTransit = 'in_transit';
    /** Destination measurement recorded. */
    case Delivered = 'delivered';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return __('trips.statuses.'.$this->value);
    }
}
