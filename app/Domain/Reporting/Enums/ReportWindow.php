<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Enums;

use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * The windows an analysis is read over. Longer than the home page's: a margin or a carrier's loss rate
 * means little over one month. Boundaries are local to the company; "all" has no start.
 */
enum ReportWindow: string
{
    case Quarter = 'quarter';
    case Year = 'year';
    case TwelveMonths = '12m';
    case All = 'all';

    public function label(): string
    {
        return __('reports.windows.'.$this->value);
    }

    /**
     * Start and end of the window as UTC instants; a null start means "since the beginning".
     *
     * @return array{0: CarbonImmutable|null, 1: CarbonImmutable}
     */
    public function bounds(CarbonImmutable $now, DateTimeZone $zone): array
    {
        $local = $now->setTimezone($zone);

        $start = match ($this) {
            self::Quarter => $local->startOfQuarter(),
            self::Year => $local->startOfYear(),
            self::TwelveMonths => $local->startOfMonth()->subMonths(11),
            self::All => null,
        };

        return [$start?->utc(), $local->utc()];
    }

    /**
     * Calendar months covered, oldest first, each bounded in the company's own zone. "All" is read as the
     * last twenty-four months, which is as far back as a trend line stays readable.
     *
     * @return list<array{key: string, label: string, from: CarbonImmutable, to: CarbonImmutable}>
     */
    public function months(CarbonImmutable $now, DateTimeZone $zone): array
    {
        $local = $now->setTimezone($zone)->startOfMonth();
        $count = match ($this) {
            self::Quarter => (int) $local->month - (int) $local->startOfQuarter()->month + 1,
            self::Year => (int) $local->month,
            self::TwelveMonths => 12,
            self::All => 24,
        };

        $months = [];
        for ($back = $count - 1; $back >= 0; $back--) {
            $start = $local->subMonths($back)->settings(['locale' => app()->getLocale()]);
            $months[] = [
                'key' => $start->format('Y-m'),
                'label' => $start->isoFormat('MMM YY'),
                'from' => $start->utc(),
                'to' => $start->addMonth()->utc(),
            ];
        }

        return $months;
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
