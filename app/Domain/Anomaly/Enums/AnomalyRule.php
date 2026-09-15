<?php

declare(strict_types=1);

namespace App\Domain\Anomaly\Enums;

enum AnomalyRule: string
{
    case LegShortage = 'leg_shortage';
    case LegGain = 'leg_gain';
    case OverdueInTransit = 'overdue_in_transit';
    case UnregisteredVehicle = 'unregistered_vehicle';
    case PhotoEvidenceReview = 'photo_evidence_review';
    case DuplicateTicket = 'duplicate_ticket';
    case OverCapacity = 'over_capacity';
    case Deadfreight = 'deadfreight';
    case ReconciliationOutsideTolerance = 'reconciliation_outside_tolerance';

    public function label(): string
    {
        return __('anomalies.rules.'.$this->value.'.title');
    }

    /**
     * @param  array<string, string|int>  $context
     */
    public function describe(array $context): string
    {
        return __('anomalies.rules.'.$this->value.'.detail', $context);
    }
}
