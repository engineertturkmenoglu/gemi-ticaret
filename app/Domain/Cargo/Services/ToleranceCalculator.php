<?php

declare(strict_types=1);

namespace App\Domain\Cargo\Services;

use App\Domain\Measurement\Exceptions\DimensionMismatch;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Models\ToleranceProfile;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Deterministic tolerance mathematics.
 *
 *   band            = max(reference × tolerance %, minimum tolerance)
 *   expected loss   = reference × expected loss %
 *   allowed shortage = expected loss + band      (variance ≥ −allowed shortage)
 *   allowed excess   = band                       (variance ≤ +allowed excess)
 *
 * Variance is observed − reference, so a shortage is negative.
 */
final class ToleranceCalculator
{
    public function evaluate(ToleranceProfile $profile, Quantity $reference, Quantity $variance): ToleranceEvaluation
    {
        if ($reference->dimension !== $variance->dimension) {
            throw DimensionMismatch::between($reference->dimension->value, $variance->dimension->value);
        }

        $percentOf = static fn (string $pct): BigDecimal => $reference->base->abs()->multipliedBy($pct)->dividedBy(100, 6, RoundingMode::HalfUp);

        $band = $percentOf($profile->tolerance_pct);
        if ($profile->minimum_tolerance_base !== null && BigDecimal::of($profile->minimum_tolerance_base)->isGreaterThan($band)) {
            $band = BigDecimal::of($profile->minimum_tolerance_base);
        }

        $expectedLoss = $percentOf($profile->expected_loss_pct);
        $allowedShortage = $expectedLoss->plus($band);

        $within = $variance->base->isGreaterThanOrEqualTo($allowedShortage->negated())
            && $variance->base->isLessThanOrEqualTo($band);

        return new ToleranceEvaluation(
            withinTolerance: $within,
            allowedShortage: Quantity::fromStorage($allowedShortage->toString(), $reference->dimension),
            allowedExcess: Quantity::fromStorage($band->toString(), $reference->dimension),
            expectedLoss: Quantity::fromStorage($expectedLoss->toString(), $reference->dimension),
        );
    }
}
