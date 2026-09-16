<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Enums;

/**
 * TransportLeg modes (SPEC §3.4); a truck trip is one kind of leg.
 */
enum TransportMode: string
{
    case Truck = 'truck';
    case Rail = 'rail';
    case Barge = 'barge';
    case Pipeline = 'pipeline';
    case ContainerHaul = 'container_haul';

    public function label(): string
    {
        return __('logistics.modes.'.$this->value);
    }
}
