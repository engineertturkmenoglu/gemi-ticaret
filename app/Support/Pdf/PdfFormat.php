<?php

declare(strict_types=1);

namespace App\Support\Pdf;

use App\Support\Numbers\LocaleDecimalFormatter;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * The few ways a printed document writes a figure that the screens write the same way: durations as days, hours
 * and minutes, percentages in the reader's own decimal style, times in a stated zone without the offset noise a
 * screen tooltip can afford.
 */
final class PdfFormat
{
    public static function duration(int $minutes): string
    {
        $minutes = max(0, $minutes);

        return __('laytime.duration', [
            'days' => intdiv($minutes, 1440),
            'hours' => str_pad((string) intdiv($minutes % 1440, 60), 2, '0', STR_PAD_LEFT),
            'minutes' => str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT),
        ]);
    }

    /**
     * @param  int<0, max>  $scale
     */
    public static function percent(BigDecimal|string|null $value, int $scale = 2, bool $signed = false): string
    {
        if ($value === null) {
            return '—';
        }
        $value = $value instanceof BigDecimal ? $value : BigDecimal::of($value);

        return ($signed && $value->isPositive() ? '+' : '').LocaleDecimalFormatter::number($value, $scale, app()->getLocale()).' %';
    }

    /**
     * @param  int<0, max>  $scale
     */
    public static function decimal(BigDecimal $value, int $scale = 2): string
    {
        return LocaleDecimalFormatter::number($value, $scale, app()->getLocale());
    }

    public static function at(?DateTimeInterface $instant, DateTimeZone $zone): string
    {
        return $instant === null ? '—' : CarbonImmutable::instance($instant)->setTimezone($zone)->format('d.m.Y H:i');
    }

    public static function date(?DateTimeInterface $instant): string
    {
        return $instant === null ? '—' : CarbonImmutable::instance($instant)->format('d.m.Y');
    }
}
