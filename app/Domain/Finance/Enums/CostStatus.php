<?php

declare(strict_types=1);

namespace App\Domain\Finance\Enums;

enum CostStatus: string
{
    /** Expected figure (tariff, laytime in progress); replaced as facts arrive. */
    case Estimated = 'estimated';
    /** Agreed or invoiced. */
    case Confirmed = 'confirmed';
    case Settled = 'settled';

    public function label(): string
    {
        return __('finance.cost_statuses.'.$this->value);
    }
}
