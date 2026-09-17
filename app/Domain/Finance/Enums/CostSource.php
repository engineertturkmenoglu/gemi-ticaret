<?php

declare(strict_types=1);

namespace App\Domain\Finance\Enums;

enum CostSource: string
{
    case Manual = 'manual';
    case Laytime = 'laytime';
    case Claim = 'claim';
    case CarrierRate = 'carrier_rate';
    case Contract = 'contract';
    case Invoice = 'invoice';

    public function isDerived(): bool
    {
        return $this !== self::Manual;
    }

    public function label(): string
    {
        return __('finance.cost_sources.'.$this->value);
    }
}
