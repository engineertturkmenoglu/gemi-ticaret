<?php

declare(strict_types=1);

namespace App\Domain\Operation\DTOs;

use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Models\Commodity;
use App\Models\Counterparty;
use App\Models\Port;
use App\Models\Vessel;
use Carbon\CarbonImmutable;

final readonly class OperationData
{
    /**
     * @param  CarbonImmutable|null  $etaDischarge  UTC instant
     */
    public function __construct(
        public Commodity $commodity,
        public Port $loadPort,
        public Port $dischargePort,
        public ?Vessel $vessel = null,
        public ?Counterparty $supplier = null,
        public ?Counterparty $buyer = null,
        public ?Counterparty $agent = null,
        public ?string $blQuantityValue = null,
        public ?UnitOfMeasure $blQuantityUnit = null,
        public ?CarbonImmutable $blDate = null,
        public ?CarbonImmutable $laycanStart = null,
        public ?CarbonImmutable $laycanEnd = null,
        public ?CarbonImmutable $etaDischarge = null,
        public ?string $title = null,
        public ?string $notes = null,
    ) {}

    public function blQuantity(): ?Quantity
    {
        return $this->blQuantityValue !== null && $this->blQuantityUnit !== null
            ? Quantity::of($this->blQuantityValue, $this->blQuantityUnit)
            : null;
    }
}
