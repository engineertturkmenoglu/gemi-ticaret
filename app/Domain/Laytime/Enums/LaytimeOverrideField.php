<?php

declare(strict_types=1);

namespace App\Domain\Laytime\Enums;

enum LaytimeOverrideField: string
{
    case NorTenderedAt = 'nor_tendered_at';
    case NoticeHours = 'notice_hours';
    case CommencedAt = 'commenced_at';
    case CompletedAt = 'completed_at';
    case AllowedHours = 'allowed_hours';
    /** Change whether one SOF period counts. */
    case PeriodEffect = 'period_effect';
    /** A period that is not in the statement of facts (e.g. agreed deduction). */
    case ExtraPeriod = 'extra_period';

    public function label(): string
    {
        return __('laytime.override_fields.'.$this->value);
    }

    public function isSingle(): bool
    {
        return ! in_array($this, [self::PeriodEffect, self::ExtraPeriod], true);
    }
}
