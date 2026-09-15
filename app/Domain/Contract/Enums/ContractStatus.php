<?php

declare(strict_types=1);

namespace App\Domain\Contract\Enums;

enum ContractStatus: string
{
    case Draft = 'draft';
    case Active = 'active';
    case Fulfilled = 'fulfilled';
    case Terminated = 'terminated';

    public function label(): string
    {
        return __('contracts.statuses.'.$this->value);
    }
}
