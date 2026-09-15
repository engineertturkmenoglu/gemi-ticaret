<?php

declare(strict_types=1);

namespace App\Domain\Sof\Services;

use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Sof\Enums\PortCallState;
use App\Domain\Sof\Enums\PortSide;
use App\Domain\Sof\Enums\SofCategory;
use App\Domain\Sof\Enums\SofMilestone as M;
use App\Models\SofEvent;
use Carbon\CarbonImmutable;

/**
 * Derives port-call progress from the statement of facts. Pure: same events and "now" give the
 * same result. These are operational figures, not laytime (Phase 5 applies charter-party rules).
 *
 *  state            = highest milestone reached (+ "stopped" while a stoppage is open during cargo work)
 *  waiting          = berthed − arrived
 *  gross cargo time = (completed or now) − commenced
 *  stoppages        = union of stoppage periods clipped to the gross cargo window (overlaps counted once)
 *  net working time = gross cargo time − stoppages
 *  time in port     = (sailed or now) − arrived
 */
final class PortCallProgress
{
    /**
     * @param  iterable<SofEvent>  $events  any side; `type` relation loaded
     */
    public function snapshot(iterable $events, PortSide $side, ?CarbonImmutable $now = null): PortCallSnapshot
    {
        $now ??= CarbonImmutable::now('UTC');

        $sideEvents = [];
        foreach ($events as $event) {
            if ($event->port_side === $side && $event->occurred_at->lessThanOrEqualTo($now)) {
                $sideEvents[] = $event;
            }
        }
        usort($sideEvents, static fn (SofEvent $a, SofEvent $b): int => $a->occurred_at <=> $b->occurred_at ?: $a->id <=> $b->id);

        $milestones = [];
        foreach ($sideEvents as $event) {
            $milestone = $event->type->milestone;
            if ($milestone !== null && ! isset($milestones[$milestone->value])) {
                $milestones[$milestone->value] = $event;
            }
        }
        $at = static fn (M $m): ?CarbonImmutable => isset($milestones[$m->value]) ? $milestones[$m->value]->occurred_at : null;

        $stoppages = array_values(array_filter($sideEvents, static fn (SofEvent $e): bool => $e->type->is_period && $e->type->category === SofCategory::Stoppage));
        $openStoppages = array_values(array_filter($stoppages, static fn (SofEvent $e): bool => $e->ended_at === null));

        $commenced = $at(M::CommencedCargo);
        $completed = $at(M::CompletedCargo);
        $cargoEnd = $completed ?? $now;

        $grossCargo = $commenced !== null ? $this->minutes($commenced, $cargoEnd) : null;
        $stoppageMinutes = $commenced !== null ? $this->unionMinutes($stoppages, $commenced, $cargoEnd, $now) : 0;

        $arrived = $at(M::Arrived) ?? $at(M::NorTendered);
        $berthed = $at(M::Berthed);

        $state = $this->state($milestones, $completed === null && $commenced !== null && $openStoppages !== []);

        $used = array_map(static fn (SofEvent $e): DataConfidence => $e->confidence, array_values($milestones));

        return new PortCallSnapshot(
            side: $side,
            state: $state,
            milestones: $milestones,
            waitingBeforeBerthMinutes: $arrived !== null && $berthed !== null ? $this->minutes($arrived, $berthed) : null,
            grossCargoMinutes: $grossCargo,
            stoppageMinutes: $stoppageMinutes,
            netWorkingMinutes: $grossCargo !== null ? max(0, $grossCargo - $stoppageMinutes) : null,
            timeInPortMinutes: $arrived !== null ? $this->minutes($arrived, $at(M::Sailed) ?? $now) : null,
            openStoppages: $openStoppages,
            confidence: $used === [] ? DataConfidence::Missing : DataConfidence::weakest($used),
            calculatedAt: $now,
        );
    }

    /**
     * @param  array<string, SofEvent>  $milestones
     */
    private function state(array $milestones, bool $stoppageOpenDuringCargo): PortCallState
    {
        $has = static fn (M $m): bool => isset($milestones[$m->value]);

        return match (true) {
            $has(M::Sailed) => PortCallState::Departed,
            $has(M::CompletedCargo) => PortCallState::Completed,
            $has(M::CommencedCargo) => $stoppageOpenDuringCargo ? PortCallState::Stopped : PortCallState::Working,
            $has(M::Berthed) => PortCallState::Berthed,
            $has(M::Arrived), $has(M::NorTendered), $has(M::NorAccepted) => PortCallState::Awaiting,
            default => PortCallState::NotArrived,
        };
    }

    /**
     * @param  list<SofEvent>  $periods
     */
    private function unionMinutes(array $periods, CarbonImmutable $windowStart, CarbonImmutable $windowEnd, CarbonImmutable $now): int
    {
        $intervals = [];
        foreach ($periods as $period) {
            $start = $period->occurred_at->max($windowStart);
            $end = ($period->ended_at ?? $now)->min($windowEnd);
            if ($end->greaterThan($start)) {
                $intervals[] = [$start->getTimestamp(), $end->getTimestamp()];
            }
        }

        usort($intervals, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        $total = 0;
        $current = null;
        foreach ($intervals as [$start, $end]) {
            if ($current === null || $start > $current[1]) {
                if ($current !== null) {
                    $total += $current[1] - $current[0];
                }
                $current = [$start, $end];
            } else {
                $current[1] = max($current[1], $end);
            }
        }
        if ($current !== null) {
            $total += $current[1] - $current[0];
        }

        return intdiv($total, 60);
    }

    private function minutes(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return max(0, intdiv($to->getTimestamp() - $from->getTimestamp(), 60));
    }
}
