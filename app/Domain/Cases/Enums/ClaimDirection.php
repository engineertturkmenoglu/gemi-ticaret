<?php

declare(strict_types=1);

namespace App\Domain\Cases\Enums;

enum ClaimDirection: string
{
    /** We claim money from the counterparty; the time bar is our deadline. */
    case Receivable = 'receivable';
    /** The counterparty claims money from us; a claim after the time bar can be rejected. */
    case Payable = 'payable';

    public function label(): string
    {
        return __('cases.directions_claim.'.$this->value);
    }
}
