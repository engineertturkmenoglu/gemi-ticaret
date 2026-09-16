<?php

declare(strict_types=1);

namespace App\Domain\Finance\DTOs;

use App\Domain\Finance\Enums\RateBasis;
use App\Domain\Reconciliation\Enums\TransportMode;
use App\Models\Commodity;
use App\Models\Counterparty;
use App\Models\Port;
use Carbon\CarbonImmutable;

final readonly class CarrierRateData
{
    public function __construct(
        public Counterparty $carrier,
        public TransportMode $mode,
        public RateBasis $basis,
        public string $amount,
        public string $currency,
        public CarbonImmutable $validFrom,
        public ?CarbonImmutable $validTo = null,
        public ?Commodity $commodity = null,
        public ?Port $loadPort = null,
        public ?Port $dischargePort = null,
        public ?string $destination = null,
        public ?string $minimumCharge = null,
        public ?string $notes = null,
    ) {}
}
