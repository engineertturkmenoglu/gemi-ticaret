<?php

declare(strict_types=1);

namespace App\Domain\Operation\ValueObjects;

use App\Domain\Laytime\ValueObjects\LaytimeResult;
use App\Domain\Measurement\ValueObjects\Quantity;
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
    ) {}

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
        return $this->requiredPerDay !== null && $this->legs > 0 && $this->last24Hours->compareTo($this->requiredPerDay) < 0;
    }
}
