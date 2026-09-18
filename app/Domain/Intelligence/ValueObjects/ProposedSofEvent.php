<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\ValueObjects;

use App\Domain\Sof\Enums\PortSide;
use App\Models\SofEventType;
use Carbon\CarbonImmutable;
use DateTimeZone;

/**
 * One proposed statement-of-facts entry, still in the **port's local time as the document writes it**. The
 * model never does timezone arithmetic: local times are converted to UTC when a person confirms the event.
 *
 * Canonical form (what the proposal stores and a person edits):
 *   `<type code>|<load|discharge>|<YYYY-MM-DD HH:MM>|<YYYY-MM-DD HH:MM or empty>`
 */
final readonly class ProposedSofEvent
{
    public function __construct(
        public SofEventType $type,
        public PortSide $portSide,
        public CarbonImmutable $startsAtLocal,
        public ?CarbonImmutable $endsAtLocal,
    ) {}

    public function encode(): string
    {
        return implode('|', [
            $this->type->code,
            $this->portSide->value,
            $this->startsAtLocal->format('Y-m-d H:i'),
            $this->endsAtLocal?->format('Y-m-d H:i') ?? '',
        ]);
    }

    public function startsAtUtc(DateTimeZone $zone): CarbonImmutable
    {
        return CarbonImmutable::parse($this->startsAtLocal->format('Y-m-d H:i'), $zone)->setTimezone('UTC');
    }

    public function endsAtUtc(DateTimeZone $zone): ?CarbonImmutable
    {
        return $this->endsAtLocal === null
            ? null
            : CarbonImmutable::parse($this->endsAtLocal->format('Y-m-d H:i'), $zone)->setTimezone('UTC');
    }
}
