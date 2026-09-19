<?php

declare(strict_types=1);

namespace App\Domain\Invoicing\Actions;

use App\Domain\Invoicing\DTOs\InvoiceData;
use App\Domain\Invoicing\Enums\InvoiceDirection;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Exceptions\InvalidInvoice;
use App\Domain\Invoicing\Services\InvoiceTotals;
use App\Domain\Money\Exceptions\InvalidExchangeRate;
use App\Domain\Money\Services\TransactionRate;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Operation\Services\CompanySequenceGenerator;
use App\Models\Invoice;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Throwable;

/**
 * Creates or edits an invoice header. Receivable invoices get a gapless INV-YYYY-NNNN number; payable invoices keep
 * the counterparty's number. Closed invoices are read-only.
 */
final readonly class SaveInvoice
{
    public function __construct(
        private ConnectionInterface $db,
        private CompanySequenceGenerator $sequences,
        private InvoiceTotals $totals,
        private TransactionRate $rates,
        private TenantContext $tenant,
    ) {}

    public function __invoke(User $actor, Operation $operation, InvoiceData $data, ?Invoice $invoice = null): Invoice
    {
        if ($invoice !== null && ! $invoice->status->isEditable()) {
            throw new InvalidInvoice('status', 'invoices.errors.not_editable');
        }
        try {
            Money::zero($data->currency);
            $tax = $data->taxAmount !== null ? Money::of($data->taxAmount, $data->currency) : null;
        } catch (Throwable) {
            throw new InvalidInvoice('currency', 'invoices.errors.currency');
        }
        if ($tax !== null && $tax->amount->isNegative()) {
            throw new InvalidInvoice('tax_amount', 'invoices.errors.tax');
        }
        if ($data->direction === InvoiceDirection::Payable && trim($data->number) === '') {
            throw new InvalidInvoice('number', 'invoices.errors.number_required');
        }
        if ($data->document !== null && ($data->document->documentable_type !== 'operation' || $data->document->documentable_id !== $operation->id)) {
            throw new InvalidInvoice('document', 'quantities.errors.document_not_in_operation');
        }

        $reporting = $this->tenant->requireCompany()->reporting_currency;
        try {
            $rate = $this->rates->resolve(Money::zero($data->currency)->currency, $reporting, $data->issueDate, $data->exchangeRate, $invoice?->bookedRate());
        } catch (InvalidExchangeRate) {
            throw new InvalidInvoice('exchange_rate', 'invoices.errors.exchange_rate');
        }

        return $this->db->transaction(function () use ($actor, $operation, $data, $invoice, $tax, $rate, $reporting): Invoice {
            $now = CarbonImmutable::now('UTC');
            $number = match (true) {
                $invoice !== null => $invoice->number,
                $data->direction === InvoiceDirection::Receivable => sprintf('INV-%d-%04d', $now->year, $this->sequences->next('invoice:'.$now->year)),
                default => trim($data->number),
            };

            $invoice ??= new Invoice;
            $invoice->forceFill([
                'operation_id' => $operation->id,
                'contract_id' => $data->contract?->id,
                'counterparty_id' => $data->counterparty->id,
                'direction' => $data->direction,
                'stage' => $data->stage,
                'status' => $invoice->status ?? InvoiceStatus::Draft,
                'number' => $number,
                'issue_date' => $data->issueDate->toDateString(),
                'due_date' => $data->dueDate?->toDateString(),
                'currency' => Money::zero($data->currency)->currency,
                'exchange_rate' => $rate?->rate->rate->toScale(ExchangeRate::SCALE)->toString(),
                'exchange_rate_to' => $rate !== null ? $reporting : null,
                'exchange_rate_source' => $rate?->rate->source,
                'tax_amount' => $tax?->toStorage(),
                'document_id' => $data->document?->id,
                'notes' => $data->notes !== null && trim($data->notes) !== '' ? trim($data->notes) : null,
                'created_by_user_id' => $invoice->created_by_user_id ?? $actor->id,
            ])->save();

            return $this->totals->recalculate($invoice);
        });
    }
}
