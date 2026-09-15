<?php

declare(strict_types=1);

namespace App\Domain\Evidence\Enums;

enum PhotoVerificationStatus: string
{
    /** Capture time and place were both checked and agree with the measurement. */
    case Consistent = 'consistent';
    /** Nothing contradicts the measurement, but time or place could not be checked. */
    case Partial = 'partial';
    /** At least one inconsistency: a person should review the evidence. */
    case Review = 'review';

    public function label(): string
    {
        return __('evidence.statuses.'.$this->value);
    }
}
