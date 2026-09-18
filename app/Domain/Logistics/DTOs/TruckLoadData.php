<?php

declare(strict_types=1);

namespace App\Domain\Logistics\DTOs;

use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Models\Counterparty;
use App\Models\Driver;
use App\Models\OperationVessel;
use Carbon\CarbonImmutable;

final readonly class TruckLoadData
{
    /**
     * @param  list<string>  $sealNumbers
     */
    public function __construct(
        public string $vehicle,
        public WeighbridgeReading $reading,
        public CarbonImmutable $measuredAt,
        public DataConfidence $confidence = DataConfidence::Confirmed,
        public ?string $trailer = null,
        public ?Counterparty $carrier = null,
        /** Which vessel of the operation this truck was loaded from. */
        public ?OperationVessel $operationVessel = null,
        public ?Driver $driver = null,
        public ?string $ticketNumber = null,
        public ?string $waybillNumber = null,
        public ?string $destination = null,
        public array $sealNumbers = [],
        public ?string $clientUuid = null,
        public ?string $latitude = null,
        public ?string $longitude = null,
    ) {}
}
