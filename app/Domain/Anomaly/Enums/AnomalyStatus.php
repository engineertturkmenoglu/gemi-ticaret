<?php

declare(strict_types=1);

namespace App\Domain\Anomaly\Enums;

enum AnomalyStatus: string
{
    case Open = 'open';
    case Acknowledged = 'acknowledged';
    /** A person decided it is not a problem (reason required); detection does not reopen it. */
    case Dismissed = 'dismissed';
    /** The condition disappeared (set by detection only); reopens if it comes back. */
    case Resolved = 'resolved';

    public function label(): string
    {
        return __('anomalies.statuses.'.$this->value);
    }

    public function isActive(): bool
    {
        return in_array($this, [self::Open, self::Acknowledged], true);
    }

    /**
     * Transitions a person may make.
     *
     * @return list<self>
     */
    public function manualTargets(): array
    {
        return match ($this) {
            self::Open => [self::Acknowledged, self::Dismissed],
            self::Acknowledged => [self::Open, self::Dismissed],
            self::Dismissed => [self::Open],
            self::Resolved => [],
        };
    }
}
