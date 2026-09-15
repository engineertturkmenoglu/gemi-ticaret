<?php

declare(strict_types=1);

namespace App\Domain\Time\Services;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * The only place UTC instants become human-readable local times. Always states the zone.
 */
final readonly class DisplayTime
{
    public function __construct(private TimezoneResolver $timezones) {}

    public function local(DateTimeInterface $instant, ?DateTimeZone $zone = null): CarbonImmutable
    {
        $local = CarbonImmutable::instance($instant)->setTimezone($zone ?? $this->timezones->forViewer());
        $local->settings(['locale' => app()->getLocale()]);

        return $local;
    }

    /**
     * e.g. "15 Sep 2026 14:05 (GMT+03:00)" / "15 Eyl 2026 14:05 (GMT+03:00)".
     */
    public function format(DateTimeInterface $instant, ?DateTimeZone $zone = null, bool $withSeconds = false): string
    {
        $local = $this->local($instant, $zone);

        return $local->isoFormat($withSeconds ? 'D MMM YYYY HH:mm:ss' : 'D MMM YYYY HH:mm')
            .' ('.$this->offsetLabel($local).')';
    }

    public function iso(DateTimeInterface $instant): string
    {
        return CarbonImmutable::instance($instant)->utc()->toIso8601ZuluString('microsecond');
    }

    private function offsetLabel(CarbonImmutable $local): string
    {
        return $local->getTimezone()->getName() === 'UTC' ? 'UTC' : 'GMT'.$local->format('P');
    }
}
