<?php

declare(strict_types=1);

namespace App\Domain\Contract\Enums;

/**
 * Which periods count as laytime (charter party wording).
 */
enum LaytimeBasis: string
{
    /** Sundays and holidays included. */
    case Shinc = 'shinc';
    /** Sundays and holidays excepted. */
    case Shex = 'shex';
    /** Saturdays, Sundays and holidays excepted. */
    case Sshex = 'sshex';
    /** Sundays and holidays excepted, even if used. */
    case Shexeiu = 'shexeiu';
    /** Sundays and holidays excepted unless used. */
    case Shexuu = 'shexuu';

    public function label(): string
    {
        return __('contracts.laytime_bases.'.$this->value);
    }
}
