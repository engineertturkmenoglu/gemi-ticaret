<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\Enums;

enum InvoiceDirection: string
{
    /** We issue it (sales, demurrage we claim). */
    case Receivable = 'receivable';
    /** We receive it (supplier, owners' freight, carriers, agency). */
    case Payable = 'payable';

    public function label(): string
    {
        return __('invoices.directions.'.$this->value);
    }
}
