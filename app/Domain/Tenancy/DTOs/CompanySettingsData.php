<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\DTOs;

use App\Domain\Measurement\Enums\UnitOfMeasure;

final readonly class CompanySettingsData
{
    public function __construct(
        public string $name,
        public ?string $countryCode,
        public string $defaultLocale,
        public string $defaultTimezone,
        public string $reportingCurrency,
        public UnitOfMeasure $massUnit,
        public UnitOfMeasure $volumeUnit,
    ) {}
}
