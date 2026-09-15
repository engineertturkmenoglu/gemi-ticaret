<?php

declare(strict_types=1);

namespace App\Domain\Laytime\ValueObjects;

use App\Domain\Laytime\Enums\LaytimeEffect;
use App\Models\Contract;
use App\Models\LaytimeOverride;
use App\Models\SofEvent;
use Carbon\CarbonImmutable;

/**
 * Laytime inputs together with where each came from, for display and for recording overrides' old values.
 */
final readonly class LoadedLaytime
{
    /**
     * @param  array{nor_tendered_at: SofEvent|null, commenced_at: SofEvent|null, completed_at: SofEvent|null}  $factEvents
     * @param  list<array{event: SofEvent, effect: LaytimeEffect, default: LaytimeEffect, to: CarbonImmutable}>  $sofPeriods
     * @param  list<LaytimeOverride>  $overrides
     */
    public function __construct(
        public LaytimeInputs $inputs,
        public Contract $contract,
        public array $factEvents,
        public array $sofPeriods,
        public array $overrides,
    ) {}
}
