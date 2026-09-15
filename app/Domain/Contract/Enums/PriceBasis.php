<?php

declare(strict_types=1);

namespace App\Domain\Contract\Enums;

/**
 * Many commodities price on an index (e.g. API2, Platts) plus a formula rather than a fixed price
 * (SPEC §4). The formula is recorded verbatim now; provisional/final pricing arrives in Phase 6.
 */
enum PriceBasis: string
{
    case Fixed = 'fixed';
    case Formula = 'formula';

    public function label(): string
    {
        return __('contracts.price_bases.'.$this->value);
    }
}
