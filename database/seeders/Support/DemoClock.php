<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

use Carbon\Carbon;
use Carbon\CarbonImmutable;

/**
 * Runs part of the demo story at the moment it happened. A voyage that finished three months ago was completed,
 * invoiced and audited three months ago — not on the day the demo was seeded — so its status change, its records and
 * its audit entries carry that date and the twelve-month views have a history to show.
 */
final class DemoClock
{
    /**
     * @template T
     *
     * @param  callable(): T  $story
     * @return T
     */
    public static function at(CarbonImmutable $moment, callable $story): mixed
    {
        $mutable = Carbon::getTestNow();
        $immutable = CarbonImmutable::getTestNow();
        Carbon::setTestNow($moment->toMutable());
        CarbonImmutable::setTestNow($moment);

        try {
            return $story();
        } finally {
            Carbon::setTestNow($mutable);
            CarbonImmutable::setTestNow($immutable);
        }
    }
}
