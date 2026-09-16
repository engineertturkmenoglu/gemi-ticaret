<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\Actions;

use App\Domain\Invoicing\Exceptions\InvalidInvoice;
use App\Domain\Invoicing\Services\InvoiceTotals;
use App\Models\InvoiceLine;

final readonly class DeleteInvoiceLine
{
    public function __construct(private InvoiceTotals $totals) {}

    public function __invoke(InvoiceLine $line): void
    {
        $invoice = $line->loadMissing('invoice')->invoice;
        if (! $invoice->status->isEditable()) {
            throw new InvalidInvoice('status', 'invoices.errors.not_editable');
        }

        $line->delete();
        $this->totals->recalculate($invoice);
    }
}
