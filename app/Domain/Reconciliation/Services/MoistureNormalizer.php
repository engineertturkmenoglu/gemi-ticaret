<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Services;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Wet → dry metric tonnes for moisture-governed cargo (SPEC §4):
 *
 *   dry = wet × (100 − moisture %) / 100        moisture on a wet basis, 0 ≤ m < 100
 *
 * Exact decimal arithmetic, rounded half-up to the base-unit storage scale (grams).
 */
final class MoistureNormalizer
{
    public function dry(Quantity $wet, string $moisturePct): Quantity
    {
        if ($wet->dimension !== Dimension::Mass) {
            throw new InvalidArgumentException('Moisture normalization applies to mass quantities only.');
        }

        $moisture = BigDecimal::of($moisturePct);
        if ($moisture->isNegative() || $moisture->isGreaterThanOrEqualTo(100)) {
            throw new InvalidArgumentException('Moisture must be at least 0 % and below 100 %.');
        }

        $dry = $wet->base->multipliedBy(BigDecimal::of(100)->minus($moisture))->dividedBy(100, Dimension::Mass->storageScale(), RoundingMode::HalfUp);

        return Quantity::fromStorage($dry->toString(), Dimension::Mass);
    }
}
