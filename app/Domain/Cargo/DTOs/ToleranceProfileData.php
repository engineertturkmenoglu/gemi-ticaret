<?php

declare(strict_types=1);

namespace App\Domain\Cargo\DTOs;

use App\Domain\Cargo\Enums\ToleranceScope;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Models\Commodity;
use App\Models\Port;

final readonly class ToleranceProfileData
{
    public function __construct(
        public ToleranceScope $scope,
        public string $expectedLossPct,
        public string $tolerancePct,
        public ?Commodity $commodity = null,
        public ?Port $loadPort = null,
        public ?Port $dischargePort = null,
        public ?Quantity $minimumTolerance = null,
        public ?string $notes = null,
    ) {}
}
