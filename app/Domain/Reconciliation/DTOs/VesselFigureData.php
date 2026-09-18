<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\DTOs;

use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\VesselFigureKind;
use App\Models\Counterparty;
use App\Models\Document;
use App\Models\OperationVessel;
use Carbon\CarbonImmutable;

final readonly class VesselFigureData
{
    public function __construct(
        public VesselFigureKind $kind,
        public string $quantity,
        public UnitOfMeasure $unit,
        public CarbonImmutable $measuredAt,
        public DataConfidence $confidence,
        public ?string $moisturePct = null,
        /** The vessel this figure belongs to; required once an operation carries more than one. */
        public ?OperationVessel $operationVessel = null,
        public ?Counterparty $surveyor = null,
        public ?Document $sourceDocument = null,
        public ?string $reference = null,
        public ?string $notes = null,
        public ?string $damaged = null,
    ) {}
}
