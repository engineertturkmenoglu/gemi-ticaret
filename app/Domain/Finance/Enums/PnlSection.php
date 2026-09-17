<?php

declare(strict_types=1);

namespace App\Domain\Finance\Enums;

/**
 * Where a P&L line belongs and which way it moves the result.
 */
enum PnlSection: string
{
    case Revenue = 'revenue';
    case Cost = 'cost';
    case Credit = 'credit';

    /**
     * +1 adds to the result, −1 takes away from it.
     */
    public function sign(): int
    {
        return $this === self::Cost ? -1 : 1;
    }

    public function label(): string
    {
        return __('finance.pnl.sections.'.$this->value);
    }
}
