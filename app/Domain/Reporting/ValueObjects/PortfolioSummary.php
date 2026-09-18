<?php

declare(strict_types=1);

namespace App\Domain\Reporting\ValueObjects;

use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The portfolio at a moment, in the company's reporting currency: what is moving, what is at risk, what is
 * owed and what has been earned. Every figure here is calculated by the same services the operation screens
 * use — this is a roll-up, never a second opinion.
 */
final readonly class PortfolioSummary
{
    /**
     * @param  array<string, int>  $operationsByStatus
     * @param  array<string, int>  $exceptionsBySeverity
     * @param  list<array{operation: string, title: string|null, ulid: string, demurrage: Money}>  $onDemurrage
     * @param  list<array{reference: string, title: string, ulid: string, due: CarbonImmutable, days: int, amount: Money|null}>  $timeBars
     * @param  list<array{number: string, counterparty: string, ulid: string, total: Money, overbilled: bool}>  $invoicesToApprove
     * @param  list<array{reference: string, ulid: string, result: Money, revenue: Money, margin: BigDecimal|null}>  $completed
     * @param  list<string>  $gaps  figures that could not be calculated, each a translation key
     */
    public function __construct(
        public string $currency,
        public CarbonImmutable $asOf,
        public int $activeOperations,
        public array $operationsByStatus,
        public ?Quantity $cargoInProgress,
        public ?Quantity $deliveredThisWeek,
        public array $exceptionsBySeverity,
        public int $openClaims,
        public Money $claimedReceivable,
        public Money $claimedPayable,
        public Money $recovered,
        public array $onDemurrage,
        public Money $demurrageExposure,
        public array $timeBars,
        public array $invoicesToApprove,
        public Money $payableAwaitingApproval,
        public int $overbilledInvoices,
        public array $completed,
        public Money $completedResult,
        public int $unconvertedLines,
        public array $gaps,
    ) {}

    public function exceptionCount(): int
    {
        return array_sum($this->exceptionsBySeverity);
    }

    public function claimsAtRisk(): int
    {
        return count(array_filter($this->timeBars, fn (array $row) => $row['days'] <= 14));
    }
}
