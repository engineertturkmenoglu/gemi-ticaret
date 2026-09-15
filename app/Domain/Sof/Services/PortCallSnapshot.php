<?php

declare(strict_types=1);

namespace App\Domain\Sof\Services;

use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Sof\Enums\PortCallState;
use App\Domain\Sof\Enums\PortSide;
use App\Domain\Sof\Enums\SofMilestone;
use App\Models\SofEvent;
use Carbon\CarbonImmutable;

/**
 * Deterministic figures of one port call. Durations are whole minutes.
 */
final readonly class PortCallSnapshot
{
    /**
     * @param  array<string, SofEvent>  $milestones  first event per SofMilestone value
     * @param  list<SofEvent>  $openStoppages
     */
    public function __construct(
        public PortSide $side,
        public PortCallState $state,
        public array $milestones,
        public ?int $waitingBeforeBerthMinutes,
        public ?int $grossCargoMinutes,
        public int $stoppageMinutes,
        public ?int $netWorkingMinutes,
        public ?int $timeInPortMinutes,
        public array $openStoppages,
        public DataConfidence $confidence,
        public CarbonImmutable $calculatedAt,
    ) {}

    public function at(SofMilestone $milestone): ?CarbonImmutable
    {
        return isset($this->milestones[$milestone->value]) ? $this->milestones[$milestone->value]->occurred_at : null;
    }

    public function event(SofMilestone $milestone): ?SofEvent
    {
        return $this->milestones[$milestone->value] ?? null;
    }
}
