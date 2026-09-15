<?php

declare(strict_types=1);

namespace App\Domain\Cases\Services;

use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;

/**
 * Case timeline entries are dated by calendar day in the company's time zone: a status change made
 * shortly after midnight in Istanbul belongs to that day, not to the previous UTC day.
 */
final readonly class CaseCalendar
{
    public function __construct(private TenantContext $tenant) {}

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now($this->tenant->requireCompany()->default_timezone)->startOfDay();
    }

    public function isFuture(CarbonImmutable $day): bool
    {
        return $day->toDateString() > $this->today()->toDateString();
    }
}
