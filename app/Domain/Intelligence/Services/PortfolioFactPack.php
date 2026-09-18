<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Services;

use App\Domain\Anomaly\Enums\AnomalySeverity;
use App\Domain\Intelligence\ValueObjects\Fact;
use App\Domain\Intelligence\ValueObjects\FactPack;
use App\Domain\Measurement\Services\QuantityFormatter;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reporting\ValueObjects\PortfolioSummary;

/**
 * The executive roll-up flattened into citable facts. Same rule as for one operation: only deterministic
 * figures, each with an id, and a figure that does not exist is handed over as a stated gap.
 */
final readonly class PortfolioFactPack
{
    public function __construct(private QuantityFormatter $quantities) {}

    public function for(PortfolioSummary $summary): FactPack
    {
        /** @var list<array{string, string, string|null, string|null}> $rows */
        $rows = [];
        $add = function (string $key, string $label, ?string $value, ?string $note = null) use (&$rows): void {
            $rows[] = [$key, $label, $value, $note];
        };

        $add('portfolio.currency', 'Reporting currency', $summary->currency);
        $add('operations.active', 'Operations under way (arrived, berthed or discharging)', (string) $summary->activeOperations);
        $statuses = [];
        foreach ($summary->operationsByStatus as $status => $count) {
            $statuses[] = OperationStatus::from($status)->label().': '.$count;
        }
        $add('operations.open', 'Open operations by status', $statuses === [] ? null : implode(', ', $statuses));
        $add('cargo.in_progress', 'Cargo on the water or discharging (bill of lading quantities)',
            $summary->cargoInProgress !== null ? $this->quantities->format($summary->cargoInProgress) : null);
        $add('cargo.last_7_days', 'Weighed at the port in the last 7 days',
            $summary->deliveredThisWeek !== null ? $this->quantities->format($summary->deliveredThisWeek) : null);

        $severities = [];
        foreach (AnomalySeverity::cases() as $severity) {
            $count = $summary->exceptionsBySeverity[$severity->value] ?? 0;
            if ($count > 0) {
                $severities[] = $severity->label().': '.$count;
            }
        }
        $add('exceptions.open', 'Open exceptions', (string) $summary->exceptionCount(), $severities === [] ? null : implode(', ', $severities));

        $add('claims.open', 'Open claims', (string) $summary->openClaims);
        $add('claims.receivable', 'Claimed from others ('.$summary->currency.')', $summary->claimedReceivable->isZero() ? null : $summary->claimedReceivable->format());
        $add('claims.payable', 'Claimed against us ('.$summary->currency.')', $summary->claimedPayable->isZero() ? null : $summary->claimedPayable->format());
        $add('claims.recovered', 'Recovered so far ('.$summary->currency.')', $summary->recovered->isZero() ? null : $summary->recovered->format());
        $add('claims.at_risk', 'Claims whose time bar is within 14 days', (string) $summary->claimsAtRisk());

        $next = $summary->timeBars[0] ?? null;
        $add('claims.next_time_bar', 'Nearest time bar',
            $next !== null ? $next['due']->toDateString() : null,
            $next !== null ? $next['reference'].' — '.$next['title'].', '.$next['days'].' day(s) away' : null);

        $add('laytime.on_demurrage', 'Operations on demurrage now', (string) count($summary->onDemurrage),
            $summary->onDemurrage === [] ? null : implode(', ', array_map(fn (array $row) => $row['operation'].' '.$row['demurrage']->format(), $summary->onDemurrage)));
        $add('laytime.exposure', 'Demurrage running against us ('.$summary->currency.')', $summary->demurrageExposure->isZero() ? null : $summary->demurrageExposure->format());

        $add('invoices.to_approve', 'Received invoices waiting for a decision', (string) count($summary->invoicesToApprove),
            $summary->payableAwaitingApproval->isZero() ? null : $summary->payableAwaitingApproval->format().' in total');
        $add('invoices.overbilled', 'Of those, above what our records support', (string) $summary->overbilledInvoices);

        $add('result.completed_count', 'Operations finished in the last 90 days with figures', (string) count($summary->completed));
        $add('result.completed', 'Their combined result ('.$summary->currency.')', $summary->completed === [] ? null : $summary->completedResult->format());
        $margins = array_filter(array_map(
            fn (array $row) => $row['margin'] !== null ? $row['reference'].' '.$row['margin']->toString().' %' : null,
            $summary->completed,
        ));
        $add('result.margins', 'Margin per finished operation', $margins === [] ? null : implode(', ', $margins));
        $add('data.unconverted', 'Amounts left out for want of a stored exchange rate', $summary->unconvertedLines > 0 ? (string) $summary->unconvertedLines : null);

        $facts = [];
        foreach ($rows as $index => [$key, $label, $value, $note]) {
            $facts[] = new Fact('F'.($index + 1), $key, $label, $value, null, $note);
        }

        return new FactPack($facts);
    }
}
