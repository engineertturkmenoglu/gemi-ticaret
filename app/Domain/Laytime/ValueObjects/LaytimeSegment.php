<?php

declare(strict_types=1);

namespace App\Domain\Laytime\ValueObjects;

use App\Domain\Laytime\Enums\LaytimeSegmentKind;
use Carbon\CarbonImmutable;

final readonly class LaytimeSegment
{
    /**
     * @param  list<string>  $reasons  period codes or calendar reasons (sunday, saturday, holiday)
     */
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public LaytimeSegmentKind $kind,
        public array $reasons = [],
    ) {}

    public function minutes(): int
    {
        return (int) $this->from->diffInMinutes($this->to);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return ['from' => $this->from->toIso8601ZuluString(), 'to' => $this->to->toIso8601ZuluString(), 'minutes' => $this->minutes(), 'kind' => $this->kind->value, 'reasons' => $this->reasons];
    }
}
