<?php

declare(strict_types=1);

namespace App\Domain\Sof\Enums;

use App\Domain\Operation\Enums\OperationStatus;

/**
 * Where a vessel stands at one port, derived only from recorded SOF milestones and periods.
 */
enum PortCallState: string
{
    case NotArrived = 'not_arrived';
    case Awaiting = 'awaiting';
    case Berthed = 'berthed';
    case Working = 'working';
    case Stopped = 'stopped';
    case Completed = 'completed';
    case Departed = 'departed';

    /**
     * The operation status this discharge-port state implies (null = no implication).
     */
    public function impliedDischargeStatus(): ?OperationStatus
    {
        return match ($this) {
            self::NotArrived => null,
            self::Awaiting => OperationStatus::Arrived,
            self::Berthed => OperationStatus::Berthed,
            self::Working, self::Stopped => OperationStatus::Discharging,
            self::Completed, self::Departed => OperationStatus::Completed,
        };
    }

    public function label(): string
    {
        return __('sof.states.'.$this->value);
    }
}
