<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Services;

use App\Domain\Anomaly\Enums\AnomalySeverity;
use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Cases\Services\CaseCalendar;
use App\Domain\Finance\Services\OperationPnl;
use App\Domain\Invoicing\Enums\InvoiceDirection;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Invoicing\Services\InvoiceReconciliation;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\Services\MoneyConverter;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Operation\Services\OperationProgressReport;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Domain\Reporting\ValueObjects\PortfolioSummary;
use App\Models\Anomaly;
use App\Models\CaseFile;
use App\Models\Invoice;
use App\Models\LaytimeCalculation;
use App\Models\MeasurementEvent;
use App\Models\Operation;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * The executive roll-up: how many operations are moving, what quantity is in progress, what is being chased,
 * what is owed and what the finished operations made. Each figure comes from the service that owns it, so the
 * dashboard can never disagree with the screen it summarises.
 *
 * Amounts in another currency are converted with the stored rate of the record's own date; a line with no rate
 * is counted as a gap, never as zero.
 */
final readonly class PortfolioReport
{
    /** Completed operations this far back are read for their result. */
    private const int RESULT_WINDOW_DAYS = 90;

    private const int RESULT_LIMIT = 25;

    /** Active operations read in full for the roll-up; beyond this the figures are a sample, not a total. */
    private const int ACTIVE_LIMIT = 25;

    public function __construct(
        private OperationProgressReport $progress,
        private OperationPnl $pnl,
        private InvoiceReconciliation $invoiceCheck,
        private MoneyConverter $converter,
        private CaseCalendar $calendar,
        private TenantContext $tenant,
    ) {}

    public function summary(?CarbonImmutable $asOf = null): PortfolioSummary
    {
        $company = $this->tenant->requireCompany();
        $currency = $company->reporting_currency;
        $asOf ??= CarbonImmutable::now('UTC');
        $today = $this->calendar->today();
        $zero = Money::zero($currency);
        $gaps = [];
        $unconverted = 0;

        // A figure booked at a rate is converted at that rate; anything else asks the stored table.
        $convert = function (Money $money, CarbonImmutable $on, ?ExchangeRate $booked = null) use ($currency, &$unconverted): ?Money {
            if ($money->currency === $currency) {
                return $money;
            }
            $converted = $this->converter->tryConvertBooked($money, $booked, $currency, $on);
            if ($converted === null) {
                $unconverted++;

                return null;
            }

            return $converted->converted;
        };

        // What is moving
        $operations = Operation::query()->open()->with('commodity')->get();
        $byStatus = [];
        foreach ($operations as $operation) {
            $byStatus[$operation->status->value] = ($byStatus[$operation->status->value] ?? 0) + 1;
        }
        $active = $operations->filter(fn (Operation $operation) => in_array($operation->status, [
            OperationStatus::Arrived, OperationStatus::Berthed, OperationStatus::Discharging,
        ], true));

        // Read each active operation through the same progress service its own screen uses, so the roll-up
        // cannot disagree with the screen it summarises.
        $cargo = null;
        $onDemurrage = [];
        $demurrage = $zero;
        foreach ($active->take(self::ACTIVE_LIMIT) as $operation) {
            $progress = $this->progress->for($operation, $asOf);
            $quantity = $progress->reference;
            if ($quantity !== null && ($cargo === null || $cargo->dimension === $quantity->dimension)) {
                $cargo = $cargo === null ? $quantity : $cargo->plus($quantity);
            }

            // Only demurrage we owe: laytime counted under a sale is the buyer's debt to us.
            $money = $progress->demurrageAgainstUs();
            if ($money === null || $progress->laytime === null) {
                continue;
            }
            // Valued at the rate whoever closed the calculation chose, when they chose one.
            $calculation = LaytimeCalculation::query()->where('operation_id', $operation->id)->latest('id')->first();
            $converted = $convert($money, $progress->laytime->endedAt, $calculation?->bookedRate());
            if ($converted === null) {
                continue;
            }
            $demurrage = $demurrage->plus($converted);
            $onDemurrage[] = ['operation' => $operation->reference, 'title' => $operation->title, 'ulid' => $operation->ulid, 'demurrage' => $converted];
        }

        // What is being chased
        $exceptions = [];
        foreach (Anomaly::query()->active()->toBase()->selectRaw('severity, count(*) as total')->groupBy('severity')->get() as $row) {
            $exceptions[(string) $row->severity] = (int) $row->total;
        }
        $bySeverity = [];
        foreach (AnomalySeverity::cases() as $severity) {
            if (($exceptions[$severity->value] ?? 0) > 0) {
                $bySeverity[$severity->value] = $exceptions[$severity->value];
            }
        }

        // Claims and their deadlines
        $claims = CaseFile::query()->whereNotIn('status', [CaseStatus::Recovered, CaseStatus::WrittenOff])
            ->with('operation:id,ulid,reference')->get();
        $claimedReceivable = $claimedPayable = $recovered = $zero;
        foreach ($claims as $claim) {
            $claimed = $claim->claimed();
            $on = $claim->submitted_at ?? $claim->created_at ?? $asOf;
            if ($claimed !== null && ($amount = $convert($claimed, $on, $claim->bookedRate())) !== null) {
                $claim->direction === ClaimDirection::Payable
                    ? $claimedPayable = $claimedPayable->plus($amount)
                    : $claimedReceivable = $claimedReceivable->plus($amount);
            }
        }
        foreach (CaseFile::query()->get() as $claim) {
            $money = $claim->recovered();
            if ($money->amount->isPositive() && ($amount = $convert($money, $claim->created_at ?? $asOf, $claim->bookedRate())) !== null) {
                $recovered = $recovered->plus($amount);
            }
        }

        $timeBars = [];
        foreach ($claims->whereNotNull('time_bar_on')->sortBy('time_bar_on') as $claim) {
            $due = $claim->time_bar_on;
            if ($due === null) {
                continue;
            }
            $claimed = $claim->claimed();
            $timeBars[] = [
                'reference' => $claim->reference,
                'title' => $claim->title,
                'ulid' => $claim->ulid,
                'due' => $due,
                'days' => (int) $today->diffInDays($due, false),
                'amount' => $claimed !== null ? $convert($claimed, $claim->submitted_at ?? $claim->created_at ?? $asOf, $claim->bookedRate()) : null,
            ];
        }

        // Invoices waiting for a decision
        $toApprove = [];
        $awaiting = $zero;
        $overbilled = 0;
        foreach (Invoice::query()->where('direction', InvoiceDirection::Payable)->where('status', InvoiceStatus::Received)
            ->with(['counterparty:id,name', 'lines', 'operation.commodity'])->orderBy('issue_date')->limit(50)->get() as $invoice) {
            $total = Money::of($invoice->total, $invoice->currency);
            $converted = $convert($total, $invoice->issue_date);
            $isOverbilled = $this->invoiceCheck->for($invoice)['overbilled'];
            if ($isOverbilled) {
                $overbilled++;
            }
            if ($converted !== null) {
                $awaiting = $awaiting->plus($converted);
            }
            $toApprove[] = [
                'number' => $invoice->number, 'counterparty' => $invoice->counterparty->name, 'ulid' => $invoice->ulid,
                'total' => $converted ?? $total, 'overbilled' => $isOverbilled,
            ];
        }

        // What the finished operations made
        $completed = [];
        $result = $zero;
        $finished = Operation::query()->whereIn('status', [OperationStatus::Completed, OperationStatus::Reconciled, OperationStatus::Closed])
            ->where('status_changed_at', '>=', $asOf->subDays(self::RESULT_WINDOW_DAYS))
            ->orderByDesc('status_changed_at')->limit(self::RESULT_LIMIT)->get();
        foreach ($finished as $operation) {
            $pnl = $this->pnl->for($operation, $currency, $asOf);
            if ($pnl->revenue->isZero() && $pnl->cost->isZero()) {
                continue;
            }
            $unconverted += count($pnl->unconverted);
            $result = $result->plus($pnl->result);
            $completed[] = [
                'reference' => $operation->reference, 'ulid' => $operation->ulid,
                'result' => $pnl->result, 'revenue' => $pnl->revenue, 'margin' => $pnl->marginPct,
            ];
        }

        if ($cargo === null && $active->isNotEmpty()) {
            $gaps[] = 'reporting.gaps.no_bl_quantity';
        }
        if ($unconverted > 0) {
            $gaps[] = 'reporting.gaps.unconverted';
        }

        return new PortfolioSummary(
            currency: $currency,
            asOf: $asOf,
            activeOperations: $active->count(),
            operationsByStatus: $byStatus,
            cargoInProgress: $cargo,
            deliveredThisWeek: $this->deliveredSince($asOf->subDays(7)),
            exceptionsBySeverity: $bySeverity,
            openClaims: $claims->count(),
            claimedReceivable: $claimedReceivable,
            claimedPayable: $claimedPayable,
            recovered: $recovered,
            onDemurrage: $onDemurrage,
            demurrageExposure: $demurrage,
            timeBars: array_slice($timeBars, 0, 10),
            invoicesToApprove: array_slice($toApprove, 0, 10),
            payableAwaitingApproval: $awaiting,
            overbilledInvoices: $overbilled,
            completed: $completed,
            completedResult: $result,
            unconvertedLines: $unconverted,
            gaps: $gaps,
        );
    }

    /**
     * Port weighbridge net across the whole portfolio since an instant — the same evidence the operation
     * progress screen counts, summed one level up.
     */
    private function deliveredSince(CarbonImmutable $since): ?Quantity
    {
        $total = MeasurementEvent::query()
            ->where('point', MeasurementPoint::WeighbridgePort)
            ->whereNull('superseded_at')
            ->where('measured_at', '>', $since)
            ->whereHas('leg', fn ($q) => $q->where('status', '!=', LegStatus::Cancelled))
            ->sum('quantity_base');

        $quantity = Quantity::fromStorage((string) ($total ?: '0'), Dimension::Mass);

        return $quantity->isZero() ? null : $quantity;
    }
}
