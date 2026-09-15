<?php

declare(strict_types=1);

namespace App\Domain\Laytime\Enums;

enum LaytimeSegmentKind: string
{
    /** Between notice of readiness and commencement of laytime (turn time). */
    case BeforeLaytime = 'before_laytime';
    case Counting = 'counting';
    case Excepted = 'excepted';
    /** After laytime expired: everything counts ("once on demurrage, always on demurrage"). */
    case Demurrage = 'demurrage';

    public function label(): string
    {
        return __('laytime.segments.'.$this->value);
    }
}
