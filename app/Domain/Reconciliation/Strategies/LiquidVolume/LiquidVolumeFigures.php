<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\LiquidVolume;

use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\ValueObjects\EvidenceReference;

/**
 * One liquid-cargo observation: observed volume with its correction factor and evidence.
 */
final readonly class LiquidVolumeFigures
{
    /**
     * @param  list<EvidenceReference>  $evidence
     */
    public function __construct(
        public Quantity $grossObservedVolume,
        public VolumeCorrectionFactor $vcf,
        public array $evidence = [],
    ) {}

    public function grossStandardVolume(): Quantity
    {
        return $this->vcf->standardize($this->grossObservedVolume);
    }
}
