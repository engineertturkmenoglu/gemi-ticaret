<?php

declare(strict_types=1);

namespace App\Domain\Operation\DTOs;

use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\DischargeReportSource;
use App\Models\Document;
use App\Models\OperationVessel;
use Carbon\CarbonImmutable;

final readonly class DischargeReportData
{
    public function __construct(
        public string $cumulative,
        public UnitOfMeasure $unit,
        public CarbonImmutable $reportedAt,
        public DischargeReportSource $source,
        public ?OperationVessel $operationVessel = null,
        public ?Document $sourceDocument = null,
        public ?string $remarks = null,
    ) {}
}
