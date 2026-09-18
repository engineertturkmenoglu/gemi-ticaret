<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Enums;

use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * The windows an owner actually asks about: this month, this quarter, this year, the last twelve
 * months. Boundaries are local to the company, because "this month" is a calendar, not an instant.
 */
enum ReportingPeriod: string
{
    case Month = 'month';
    case Quarter = 'quarter';
    case Year = 'year';
    case TwelveMonths = '12m';

    public function label(): string
    {
        return __('dashboard.periods.'.$this->value);
    }

    /**
     * Start and end of the window as UTC instants, from a local "now".
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function bounds(CarbonImmutable $now, DateTimeZone $zone): array
    {
        $local = $now->setTimezone($zone);

        $start = match ($this) {
            self::Month => $local->startOfMonth(),
            self::Quarter => $local->startOfQuarter(),
            self::Year => $local->startOfYear(),
            self::TwelveMonths => $local->startOfMonth()->subMonths(11),
        };

        return [$start->utc(), $local->utc()];
    }

    /**
     * The same length of window, immediately before this one — what "up from last month" compares to.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function previousBounds(CarbonImmutable $now, DateTimeZone $zone): array
    {
        $local = $now->setTimezone($zone);

        return match ($this) {
            self::Month => [$local->startOfMonth()->subMonth()->utc(), $local->subMonth()->utc()],
            self::Quarter => [$local->startOfQuarter()->subQuarter()->utc(), $local->subQuarter()->utc()],
            self::Year => [$local->startOfYear()->subYear()->utc(), $local->subYear()->utc()],
            self::TwelveMonths => [$local->startOfMonth()->subMonths(23)->utc(), $local->subMonths(12)->utc()],
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
