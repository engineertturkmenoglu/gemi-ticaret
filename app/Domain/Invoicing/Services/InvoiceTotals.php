<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\Services;

use App\Domain\Money\ValueObjects\Money;
use App\Models\Invoice;
use App\Models\InvoiceLine;

/**
 * Totals are always the sum of the lines plus any tax — never typed in.
 */
final class InvoiceTotals
{
    public function recalculate(Invoice $invoice): Invoice
    {
        $subtotal = $invoice->lines()->get()->reduce(
            fn (Money $carry, InvoiceLine $line) => $carry->plus(Money::of($line->amount, $invoice->currency)),
            Money::zero($invoice->currency),
        );
        $tax = $invoice->tax_amount !== null ? Money::of($invoice->tax_amount, $invoice->currency) : null;

        Invoice::withoutGenericAudit(fn () => $invoice->forceFill([
            'subtotal' => $subtotal->toStorage(),
            'total' => ($tax !== null ? $subtotal->plus($tax) : $subtotal)->toStorage(),
        ])->save());

        return $invoice;
    }
}
