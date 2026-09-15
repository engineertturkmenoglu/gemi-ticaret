<?php

declare(strict_types=1);

namespace App\Domain\Operation\Enums;

/**
 * Lifecycle of a vessel operation. Transitions are explicit (OperationStateMachine); there is no
 * way to set a status directly.
 */
enum OperationStatus: string
{
    case Draft = 'draft';
    case Planned = 'planned';
    case Nominated = 'nominated';
    case Arrived = 'arrived';
    case Berthed = 'berthed';
    case Discharging = 'discharging';
    case Completed = 'completed';
    case Reconciled = 'reconciled';
    case Closed = 'closed';
    case Cancelled = 'cancelled';

    public function order(): int
    {
        return match ($this) {
            self::Draft => 0,
            self::Planned => 1,
            self::Nominated => 2,
            self::Arrived => 3,
            self::Berthed => 4,
            self::Discharging => 5,
            self::Completed => 6,
            self::Reconciled => 7,
            self::Closed => 8,
            self::Cancelled => 99,
        };
    }

    public function isAtLeast(self $other): bool
    {
        return $this !== self::Cancelled && $this->order() >= $other->order();
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::Closed, self::Cancelled], true);
    }

    /**
     * Commercial key data (commodity, ports, BL quantity, parties) is frozen from completion on;
     * later corrections belong to reconciliation and claims with their own audit trail.
     */
    public function locksKeyData(): bool
    {
        return $this->isAtLeast(self::Completed) || $this === self::Cancelled;
    }

    public function label(): string
    {
        return __('operations.statuses.'.$this->value);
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
