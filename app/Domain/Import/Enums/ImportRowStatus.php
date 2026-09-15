<?php

declare(strict_types=1);

namespace App\Domain\Import\Enums;

enum ImportRowStatus: string
{
    case Valid = 'valid';
    case Invalid = 'invalid';
    /** Same trip earlier in the file, or already imported into this operation. */
    case Duplicate = 'duplicate';
    case Imported = 'imported';
    /** Valid at preview but refused when committed (e.g. the operation was closed meanwhile). */
    case Failed = 'failed';

    public function label(): string
    {
        return __('imports.row_statuses.'.$this->value);
    }
}
