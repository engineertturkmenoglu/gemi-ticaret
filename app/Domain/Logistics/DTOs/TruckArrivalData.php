<?php

declare(strict_types=1);

namespace App\Domain\Logistics\DTOs;

use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Reconciliation\Enums\DataConfidence;
use Carbon\CarbonImmutable;

final readonly class TruckArrivalData
{
    public function __construct(
        public WeighbridgeReading $reading,
        public CarbonImmutable $measuredAt,
        public DataConfidence $confidence = DataConfidence::Confirmed,
        public ?string $ticketNumber = null,
        public ?string $latitude = null,
        public ?string $longitude = null,
        public ?string $clientUuid = null,
    ) {}
}
