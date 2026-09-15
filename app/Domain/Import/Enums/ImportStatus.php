<?php

declare(strict_types=1);

namespace App\Domain\Import\Enums;

enum ImportStatus: string
{
    /** File stored, columns not mapped yet. */
    case Uploaded = 'uploaded';
    /** Every row checked; preview and error report available. */
    case Validated = 'validated';
    case Queued = 'queued';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    public function label(): string
    {
        return __('imports.statuses.'.$this->value);
    }

    public function isEditable(): bool
    {
        return in_array($this, [self::Uploaded, self::Validated], true);
    }

    public function isRunning(): bool
    {
        return in_array($this, [self::Queued, self::Processing], true);
    }
}
