<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Enums;

enum ScreeningOutcome: string
{
    case Clear = 'clear';
    case Hit = 'hit';
    case Cleared = 'cleared';

    public function label(): string
    {
        return __('integrations.screening_outcomes.'.$this->value);
    }

    /** A hit nobody has looked at yet is what the exception list is for. */
    public function needsAttention(): bool
    {
        return $this === self::Hit;
    }
}
