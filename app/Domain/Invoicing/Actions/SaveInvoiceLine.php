<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\Actions;

use App\Domain\Invoicing\DTOs\InvoiceLineData;
use App\Domain\Invoicing\Exceptions\InvalidInvoice;
use App\Domain\Invoicing\Services\InvoiceTotals;
use App\Domain\Money\ValueObjects\Money;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use Illuminate\Database\ConnectionInterface;
use Throwable;

final readonly class SaveInvoiceLine
{
    public function __construct(
        private ConnectionInterface $db,
        private InvoiceTotals $totals,
    ) {}

    public function __invoke(Invoice $invoice, InvoiceLineData $data): InvoiceLine
    {
        if (! $invoice->status->isEditable()) {
            throw new InvalidInvoice('status', 'invoices.errors.not_editable');
        }
        try {
            $amount = Money::of($data->amount, $invoice->currency);
        } catch (Throwable) {
            throw new InvalidInvoice('amount', 'invoices.errors.amount');
        }
        if ($amount->isZero()) {
            throw new InvalidInvoice('amount', 'invoices.errors.amount');
        }
        if (mb_strlen(trim($data->description)) < 3) {
            throw new InvalidInvoice('description', 'invoices.errors.description');
        }

        return $this->db->transaction(function () use ($invoice, $data, $amount): InvoiceLine {
            $line = new InvoiceLine;
            $line->forceFill([
                'invoice_id' => $invoice->id,
                'sort_order' => $data->sortOrder,
                'category' => $data->category,
                'description' => trim($data->description),
                'dimension' => $data->quantity?->dimension,
                'quantity_base' => $data->quantity?->toStorage(),
                'unit' => $data->unit,
                'unit_price' => $data->unitPrice,
                'amount' => $amount->toStorage(),
                'basis' => $data->basis,
            ])->save();

            $this->totals->recalculate($invoice);

            return $line;
        });
    }
}
