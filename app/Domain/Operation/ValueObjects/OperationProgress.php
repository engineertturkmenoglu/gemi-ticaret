<?php

declare(strict_types=1);

namespace App\Domain\Operation\ValueObjects;

use App\Domain\Laytime\ValueObjects\LaytimeResult;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Operation\Enums\LogisticsModel;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\ValueObjects\ReconciliationResult;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The live, evidence-backed picture of one operation (SPEC §7): how much is discharged, how fast, when it
 * finishes, where the quantity stands and what is being chased. Every figure carries its confidence.
 */
final readonly class OperationProgress
{
    /**
     * @param  array<string, int>  $activeExceptions  severity => count
     */
    public function __construct(
        public ?Quantity $reference,
        public DataConfidence $referenceConfidence,
        public Quantity $discharged,
        public DataConfidence $dischargedConfidence,
        public ?BigDecimal $progressPct,
        public ?Quantity $remaining,
        public Quantity $last24Hours,
        public ?Quantity $averagePerDay,
        public ?Quantity $requiredPerDay,
        public ?CarbonImmutable $estimatedCompletion,
        public int $legs,
        public int $inTransit,
        public int $delivered,
        public int $activeVehicles24Hours,
        public ?Quantity $averagePayload,
        public ?ReconciliationResult $reconciliation,
        public array $activeExceptions,
        public int $openCases,
        public ?LaytimeResult $laytime = null,
        // Laytime counted under a sales contract: the demurrage is the buyer's debt to us, not ours.
        public bool $laytimeReceivable = false,
        // Where the discharged figure comes from: our port weighbridge, the port's discharge reports, or nothing yet.
        public string $dischargedSource = 'none',
        public LogisticsModel $logistics = LogisticsModel::Ours,
    ) {}

    /**
     * Demurrage running against us — nothing when there is none, or when the laytime is the buyer's under a sale.
     */
    public function demurrageAgainstUs(): ?Money
    {
        $demurrage = $this->laytime?->demurrage;

        return ! $this->laytimeReceivable && $demurrage !== null && $demurrage->amount->isPositive() ? $demurrage : null;
    }

    public function hasActivity(): bool
    {
        return $this->legs > 0 || $this->reference !== null;
    }

    public function exceptionCount(): int
    {
        return array_sum($this->activeExceptions);
    }

    public function isBehindRequiredRate(): bool
    {
        return $this->requiredPerDay !== null && $this->discharged->base->isPositive() && $this->last24Hours->compareTo($this->requiredPerDay) < 0;
    }
}
