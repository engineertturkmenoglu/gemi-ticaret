<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Enums;

enum AiStatus: string
{
    case Succeeded = 'succeeded';
    case Failed = 'failed';
    case Refused = 'refused';

    public function label(): string
    {
        return __('ai.statuses.'.$this->value);
    }
}
