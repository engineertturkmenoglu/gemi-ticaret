<?php

declare(strict_types=1);

namespace App\Domain\Cargo\Services;

use App\Domain\Measurement\ValueObjects\Quantity;

final readonly class ToleranceEvaluation
{
    public function __construct(
        public bool $withinTolerance,
        public Quantity $allowedShortage,
        public Quantity $allowedExcess,
        public Quantity $expectedLoss,
    ) {}
}
