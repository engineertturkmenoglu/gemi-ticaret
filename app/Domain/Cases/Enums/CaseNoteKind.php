<?php

declare(strict_types=1);

namespace App\Domain\Cases\Enums;

enum CaseNoteKind: string
{
    case Note = 'note';
    case Correspondence = 'correspondence';
    case StatusChange = 'status_change';
    case Recovery = 'recovery';
    case Agreement = 'agreement';

    public function label(): string
    {
        return __('cases.note_kinds.'.$this->value);
    }
}
