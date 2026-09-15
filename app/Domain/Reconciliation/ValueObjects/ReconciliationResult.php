<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\ValueObjects;

use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;
use JsonSerializable;

/**
 * The common output of every reconciliation strategy (SPEC §3.3). Consumers never branch on cargo
 * type; they read this. Confidence is derived: a result cannot be stronger than its weakest line.
 */
final readonly class ReconciliationResult implements JsonSerializable
{
    public const int PERCENT_SCALE = 4;

    public DataConfidence $confidence;

    public BigDecimal $variancePct;

    /**
     * @param  Quantity  $reference  quantity the variance is measured against (e.g. BL or port total)
     * @param  Quantity  $varianceAbs  observed − reference (negative = shortage)
     * @param  list<ReconciliationLine>  $breakdown
     */
    public function __construct(
        public ReconciliationStrategyKey $strategy,
        public string $engineVersion,
        public Quantity $reference,
        public Quantity $varianceAbs,
        public bool $withinTolerance,
        public ?Money $financialExposure,
        public array $breakdown,
    ) {
        if ($breakdown === []) {
            throw new InvalidArgumentException('A reconciliation result must explain itself with at least one line.');
        }

        if ($reference->dimension !== $varianceAbs->dimension) {
            throw new InvalidArgumentException('Reference and variance must share a dimension.');
        }

        foreach ($breakdown as $line) {
            if ($line->quantity->dimension !== $reference->dimension) {
                throw new InvalidArgumentException("Line [{$line->key}] is not in the reconciliation dimension.");
            }
        }

        $this->variancePct = $reference->isZero()
            ? BigDecimal::zero()->toScale(self::PERCENT_SCALE)
            : $varianceAbs->base->multipliedBy(100)->dividedBy($reference->base, self::PERCENT_SCALE, RoundingMode::HalfUp);

        $this->confidence = DataConfidence::weakest(array_map(static fn (ReconciliationLine $l): DataConfidence => $l->confidence, $breakdown));
    }

    public function isShortage(): bool
    {
        return $this->varianceAbs->base->isNegative();
    }

    /**
     * @return list<EvidenceReference>
     */
    public function evidence(): array
    {
        $all = [];
        foreach ($this->breakdown as $line) {
            foreach ($line->evidence as $evidence) {
                $all[$evidence->type.':'.$evidence->ulid] = $evidence;
            }
        }

        return array_values($all);
    }

    /**
     * Stable fingerprint of the result, persisted with reconciliation runs for later verification.
     */
    public function fingerprint(): string
    {
        return hash('sha256', json_encode($this->jsonSerialize(), JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return [
            'strategy' => $this->strategy->value,
            'engine_version' => $this->engineVersion,
            'reference' => $this->reference->jsonSerialize(),
            'variance_abs' => $this->varianceAbs->jsonSerialize(),
            'variance_pct' => $this->variancePct->toString(),
            'within_tolerance' => $this->withinTolerance,
            'financial_exposure' => $this->financialExposure?->jsonSerialize(),
            'confidence' => $this->confidence->value,
            'breakdown' => array_map(static fn (ReconciliationLine $l): array => $l->toArray(), $this->breakdown),
        ];
    }
}
