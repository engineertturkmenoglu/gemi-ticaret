<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\ValueObjects;

use App\Domain\Cargo\Services\ToleranceEvaluation;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Enums\DataConfidence;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * One link of the quantity chain (e.g. discharge survey vs load survey): observed − reference, on a
 * wet, dry or count basis, with its tolerance verdict when a tolerance profile applies.
 */
final readonly class ReconciliationComparison
{
    public const string BASIS_WET = 'wet';

    public const string BASIS_DRY = 'dry';

    public const string BASIS_COUNT = 'count';

    public Quantity $variance;

    public BigDecimal $variancePct;

    public ?bool $withinTolerance;

    /**
     * @param  array<string, int|string>  $meta
     */
    public function __construct(
        public string $key,
        public Quantity $reference,
        public Quantity $observed,
        public string $basis,
        public DataConfidence $confidence,
        public ?ToleranceEvaluation $tolerance = null,
        public array $meta = [],
    ) {
        if ($reference->dimension !== $observed->dimension) {
            throw new InvalidArgumentException("Comparison [{$key}] mixes dimensions.");
        }

        $this->variance = $observed->minus($reference);
        $this->variancePct = $reference->isZero()
            ? BigDecimal::zero()->toScale(ReconciliationResult::PERCENT_SCALE)
            : $this->variance->base->multipliedBy(100)->dividedBy($reference->base, ReconciliationResult::PERCENT_SCALE, RoundingMode::HalfUp);
        $this->withinTolerance = $tolerance?->withinTolerance;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'basis' => $this->basis,
            'reference' => $this->reference->jsonSerialize(),
            'observed' => $this->observed->jsonSerialize(),
            'variance' => $this->variance->jsonSerialize(),
            'variance_pct' => $this->variancePct->toString(),
            'within_tolerance' => $this->withinTolerance,
            'allowed_shortage' => $this->tolerance?->allowedShortage->jsonSerialize(),
            'allowed_excess' => $this->tolerance?->allowedExcess->jsonSerialize(),
            'expected_loss' => $this->tolerance?->expectedLoss->jsonSerialize(),
            'confidence' => $this->confidence->value,
            'meta' => $this->meta,
        ];
    }
}
