<?php

declare(strict_types=1);

namespace App\Domain\Finance\Enums;

enum RateBasis: string
{
    case PerTonne = 'per_tonne';
    case PerTrip = 'per_trip';

    public function label(): string
    {
        return __('finance.rate_bases.'.$this->value);
    }
}
