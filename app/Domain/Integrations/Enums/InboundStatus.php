<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Enums;

enum InboundStatus: string
{
    case Pending = 'pending';
    case Filed = 'filed';
    case Discarded = 'discarded';

    public function label(): string
    {
        return __('integrations.inbound.statuses.'.$this->value);
    }

    public function isOpen(): bool
    {
        return $this === self::Pending;
    }
}
