<?php

declare(strict_types=1);

namespace App\Domain\Sof\Enums;

enum PortSide: string
{
    case Load = 'load';
    case Discharge = 'discharge';

    public function label(): string
    {
        return __('sof.port_sides.'.$this->value);
    }
}
