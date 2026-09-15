<?php

declare(strict_types=1);

namespace App\Domain\Sof\Enums;

/**
 * Laytime-relevant milestones. Only system event types carry them, so the laytime engine (Phase 5)
 * reads a controlled vocabulary regardless of company-specific event names.
 */
enum SofMilestone: string
{
    case Arrived = 'arrived';
    case NorTendered = 'nor_tendered';
    case NorAccepted = 'nor_accepted';
    case Berthed = 'berthed';
    case CommencedCargo = 'commenced_cargo';
    case CompletedCargo = 'completed_cargo';
    case DocumentsOnBoard = 'documents_on_board';
    case Sailed = 'sailed';

    /**
     * Natural order within one port call; used by the chronology checks.
     */
    public function sequence(): int
    {
        return match ($this) {
            self::Arrived => 1,
            self::NorTendered => 2,
            self::NorAccepted => 3,
            self::Berthed => 4,
            self::CommencedCargo => 5,
            self::CompletedCargo => 6,
            self::DocumentsOnBoard => 7,
            self::Sailed => 8,
        };
    }
}
