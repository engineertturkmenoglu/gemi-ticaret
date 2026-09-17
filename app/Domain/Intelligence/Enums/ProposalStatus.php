<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Enums;

enum ProposalStatus: string
{
    case Pending = 'pending';
    case Applied = 'applied';
    case Discarded = 'discarded';

    public function label(): string
    {
        return __('ai.proposal_statuses.'.$this->value);
    }

    public function isOpen(): bool
    {
        return $this === self::Pending;
    }
}
