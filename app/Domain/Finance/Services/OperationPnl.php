<?php

declare(strict_types=1);

namespace App\Domain\Finance\Services;

use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\PnlSection;
use App\Domain\Finance\ValueObjects\OperationPnlResult;
use App\Domain\Finance\ValueObjects\PnlLine;
use App\Domain\Invoicing\Enums\InvoiceDirection;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Money\Services\MoneyConverter;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Money\ValueObjects\Money;
use App\Models\Cost;
use App\Models\Invoice;
use App\Models\Operation;
use Carbon\CarbonImmutable;

/**
 * The result of an operation, built only from recorded evidence: the sales invoices we issued (net of tax) as
 * revenue, and the operation's cost lines — derived (cargo, freight, laytime, claims, tariffs, approved
 * invoices) or entered by hand — as costs and credits.
 *
 * Every line is converted twice: once with the rate it was booked at — the one a person chose at the moment of
 * the transaction, or failing that the stored rate of its own date — which is what the result is built on, and
 * once with the stored rate of the report date. The difference is reported as a single FX gain/loss
 * line instead of being blended into the categories, so nobody has to guess whether a swing is trading or
 * currency. A line whose currency has no rate is listed apart and left out of the totals.
 */
final readonly class OperationPnl
{
    public function __construct(private MoneyConverter $converter) {}

    public function for(Operation $operation, string $reportingCurrency, ?CarbonImmutable $asOf = null): OperationPnlResult
    {
        $asOf ??= CarbonImmutable::now('UTC')->startOfDay();
        $lines = [];

        foreach (Invoice::query()->where('operation_id', $operation->id)->where('direction', InvoiceDirection::Receivable)
            ->whereIn('status', [InvoiceStatus::Issued, InvoiceStatus::Paid])->with('counterparty:id,name')->orderBy('issue_date')->get() as $invoice) {
            $lines[] = $this->line(
                PnlSection::Revenue,
                __('finance.pnl.revenue_line', ['number' => $invoice->number, 'counterparty' => $invoice->counterparty->name]),
                null,
                Money::of($invoice->subtotal, $invoice->currency),
                $invoice->issue_date,
                $reportingCurrency,
                $asOf,
                $invoice->number,
                $invoice->stage->label(),
                $invoice->bookedRate(),
            );
        }

        foreach (Cost::query()->where('operation_id', $operation->id)->with('counterparty:id,name')
            ->orderBy('category')->orderBy('incurred_on')->get() as $cost) {
            $lines[] = $this->line(
                $cost->category->isCredit() ? PnlSection::Credit : PnlSection::Cost,
                $cost->description,
                $cost->category,
                $cost->money(),
                $cost->incurred_on,
                $reportingCurrency,
                $asOf,
                $cost->counterparty?->name,
                $cost->status->label().' · '.$cost->source->label(),
                $cost->bookedRate(),
            );
        }

        $exposure = [];
        foreach ($lines as $line) {
            $signed = $line->section->sign() === 1 ? $line->original : $line->original->negated();
            $exposure[$line->original->currency] = Money::of($exposure[$line->original->currency] ?? '0', $line->original->currency)->plus($signed)->toStorage();
        }
        ksort($exposure);

        return new OperationPnlResult(
            currency: strtoupper($reportingCurrency),
            asOf: $asOf,
            lines: $lines,
            unconverted: array_values(array_filter($lines, fn (PnlLine $line) => ! $line->isConverted())),
            exposure: $exposure,
        );
    }

    private function line(
        PnlSection $section,
        string $label,
        ?CostCategory $category,
        Money $original,
        CarbonImmutable $on,
        string $reportingCurrency,
        CarbonImmutable $asOf,
        ?string $reference,
        ?string $note,
        ?ExchangeRate $booked = null,
    ): PnlLine {
        return new PnlLine(
            section: $section,
            label: $label,
            category: $category,
            original: $original,
            on: $on,
            historical: $this->converter->tryConvertBooked($original, $booked, $reportingCurrency, $on),
            closing: $this->converter->tryConvert($original, $reportingCurrency, $asOf),
            reference: $reference,
            note: $note,
        );
    }
}
