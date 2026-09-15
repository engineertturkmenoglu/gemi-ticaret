<?php

declare(strict_types=1);

namespace App\Domain\Laytime\ValueObjects;

use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Enums\DataConfidence;
use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * Everything a laytime calculation depends on: contract terms, statement-of-facts facts and periods,
 * with any manual overrides already applied by the loader (and listed in `overrides`).
 */
final readonly class LaytimeInputs
{
    /**
     * @param  list<LaytimePeriod>  $periods
     * @param  list<string>  $holidays  local dates (Y-m-d) excepted under SHEX-type bases
     * @param  list<DataConfidence>  $confidences  of the facts used
     * @param  list<array<string, string|null>>  $overrides  field, old, new, reason, user — for transparency and hashing
     */
    public function __construct(
        public DateTimeZone $zone,
        public LaytimeBasis $basis,
        public LaytimeAllowance $allowance,
        public ?CarbonImmutable $norTenderedAt,
        public int $noticeHours,
        public ?CarbonImmutable $commencedAt,
        public ?CarbonImmutable $completedAt,
        public array $periods,
        public CarbonImmutable $now,
        public ?Money $demurrageRatePerDay = null,
        public ?Money $despatchRatePerDay = null,
        public array $holidays = [],
        public array $confidences = [],
        public array $overrides = [],
    ) {}

    public function hash(string $engineVersion): string
    {
        return hash('sha256', json_encode([
            'v' => $engineVersion,
            'zone' => $this->zone->getName(),
            'basis' => $this->basis->value,
            'allowance' => $this->allowance->canonical(),
            'nor' => $this->norTenderedAt?->toIso8601ZuluString(),
            'notice' => $this->noticeHours,
            'commenced' => $this->commencedAt?->toIso8601ZuluString(),
            // A provisional calculation changes with time; a final one does not.
            'completed' => $this->completedAt?->toIso8601ZuluString() ?? 'open@'.$this->now->format('Y-m-d H:i'),
            'periods' => array_map(fn (LaytimePeriod $p) => $p->canonical(), $this->periods),
            'dem' => $this->demurrageRatePerDay?->jsonSerialize(),
            'des' => $this->despatchRatePerDay?->jsonSerialize(),
            'holidays' => $this->holidays,
            'overrides' => $this->overrides,
        ], JSON_THROW_ON_ERROR));
    }
}
