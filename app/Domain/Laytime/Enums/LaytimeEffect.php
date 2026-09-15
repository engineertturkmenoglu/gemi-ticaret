<?php

declare(strict_types=1);

namespace App\Domain\Laytime\Enums;

/**
 * Whether time in a statement-of-facts period counts as laytime (until laytime has expired).
 */
enum LaytimeEffect: string
{
    case Counts = 'counts';
    case Excluded = 'excluded';

    public function label(): string
    {
        return __('laytime.effects.'.$this->value);
    }
}
