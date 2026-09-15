<?php

declare(strict_types=1);

namespace App\Domain\Sof\Services;

use App\Domain\Sof\Enums\PortSide;
use App\Models\SofEvent;
use Carbon\CarbonImmutable;

/**
 * Consistency checks across the events of one port side. They produce warnings, not errors: a
 * statement of facts must be recorded as signed, even when it is inconsistent — the inconsistency
 * itself is evidence for laytime disputes.
 */
final class SofChronology
{
    public const int OPEN_PERIOD_WARNING_HOURS = 24;

    /**
     * @param  iterable<SofEvent>  $events  with `type` loaded
     * @return list<SofWarning>
     */
    public function warnings(iterable $events, PortSide $side, ?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $sideEvents = [];
        foreach ($events as $event) {
            if ($event->port_side === $side) {
                $sideEvents[] = $event;
            }
        }
        usort($sideEvents, static fn (SofEvent $a, SofEvent $b): int => $a->occurred_at <=> $b->occurred_at ?: $a->id <=> $b->id);

        $warnings = [];

        // 1. Milestones out of their natural order, and repeated milestones.
        $firstByMilestone = [];
        foreach ($sideEvents as $event) {
            $milestone = $event->type->milestone;
            if ($milestone === null) {
                continue;
            }
            if (isset($firstByMilestone[$milestone->value])) {
                $warnings[] = new SofWarning('milestone_repeated', ['event' => $event->type->label()], [$firstByMilestone[$milestone->value]->ulid, $event->ulid]);

                continue;
            }
            $firstByMilestone[$milestone->value] = $event;
        }

        $milestones = array_values($firstByMilestone);
        foreach ($milestones as $i => $earlier) {
            foreach (array_slice($milestones, $i + 1) as $later) {
                // Sorted by time: a later event must not carry an earlier milestone.
                if ($later->type->milestone?->sequence() < $earlier->type->milestone?->sequence()) {
                    $warnings[] = new SofWarning('milestone_order', [
                        'first' => $later->type->label(),
                        'second' => $earlier->type->label(),
                    ], [$earlier->ulid, $later->ulid]);
                }
            }
        }

        // 2. Overlapping periods of the same type (double-counted stoppages).
        $periods = array_values(array_filter($sideEvents, static fn (SofEvent $e): bool => $e->type->is_period));
        foreach ($periods as $i => $a) {
            foreach (array_slice($periods, $i + 1) as $b) {
                if ($a->sof_event_type_id !== $b->sof_event_type_id) {
                    continue;
                }
                $aEnd = $a->ended_at ?? $now;
                if ($b->occurred_at->lessThan($aEnd)) {
                    $warnings[] = new SofWarning('period_overlap', ['event' => $a->type->label()], [$a->ulid, $b->ulid]);
                }
            }
        }

        // 3. Periods still open for too long (probably an end time was never recorded).
        foreach ($periods as $period) {
            if ($period->ended_at === null && $period->occurred_at->diffInHours($now) >= self::OPEN_PERIOD_WARNING_HOURS) {
                $warnings[] = new SofWarning('period_open', ['event' => $period->type->label(), 'hours' => (string) self::OPEN_PERIOD_WARNING_HOURS], [$period->ulid]);
            }
        }

        return $warnings;
    }
}
