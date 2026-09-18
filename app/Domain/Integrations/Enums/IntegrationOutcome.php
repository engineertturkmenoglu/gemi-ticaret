<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Enums;

enum IntegrationOutcome: string
{
    case Succeeded = 'succeeded';
    case Empty = 'empty';
    case Failed = 'failed';
    case Skipped = 'skipped';

    public function label(): string
    {
        return __('integrations.outcomes.'.$this->value);
    }
}
