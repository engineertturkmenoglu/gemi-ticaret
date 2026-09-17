<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Enums;

enum ProposalFieldStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';

    public function label(): string
    {
        return __('ai.field_statuses.'.$this->value);
    }
}
