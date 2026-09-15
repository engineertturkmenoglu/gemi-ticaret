<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\LiquidVolume;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use Brick\Math\BigDecimal;
use Brick\Math\BigNumber;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Volume correction factor to standard temperature (15 °C), as stated by the surveyor (ASTM D1250
 * tables are applied by the surveyor, not by CargoFlow). Stored at 5 decimal places.
 */
final readonly class VolumeCorrectionFactor
{
    public const int SCALE = 5;

    public BigDecimal $value;

    public function __construct(BigNumber|int|string $value)
    {
        $decimal = BigDecimal::of($value)->toScale(self::SCALE, RoundingMode::Unnecessary);

        // Physically plausible range for petroleum and chemical cargoes.
        if ($decimal->isLessThan('0.80000') || $decimal->isGreaterThan('1.10000')) {
            throw new InvalidArgumentException("Implausible volume correction factor [{$decimal}].");
        }

        $this->value = $decimal;
    }

    /**
     * Gross standard volume = gross observed volume × VCF.
     */
    public function standardize(Quantity $grossObservedVolume): Quantity
    {
        if ($grossObservedVolume->dimension !== Dimension::Volume) {
            throw new InvalidArgumentException('A volume correction factor applies to volumes only.');
        }

        return Quantity::fromStorage(
            $grossObservedVolume->base->multipliedBy($this->value)->toScale(Dimension::Volume->storageScale(), RoundingMode::HalfUp)->toString(),
            Dimension::Volume,
        );
    }
}
