<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\Enums;

enum InvoiceStage: string
{
    /** Issued on provisional figures (bill of lading quantity, provisional price). */
    case Provisional = 'provisional';
    /** Issued on final figures (outturn, final price or index settlement). */
    case Final = 'final';

    public function label(): string
    {
        return __('invoices.stages.'.$this->value);
    }
}
