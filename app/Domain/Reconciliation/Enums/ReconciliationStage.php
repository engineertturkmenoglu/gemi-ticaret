<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Enums;

enum ReconciliationStage: string
{
    /** Outturn not established yet (e.g. still discharging): the figures will change. */
    case Provisional = 'provisional';
    /** Built on the final outturn figure. */
    case Final = 'final';

    public function label(): string
    {
        return __('reconciliation.stages.'.$this->value);
    }
}
