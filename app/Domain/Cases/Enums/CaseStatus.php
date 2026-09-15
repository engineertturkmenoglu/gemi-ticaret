<?php

declare(strict_types=1);

namespace App\Domain\Cases\Enums;

/**
 * open → evidence_gathering → submitted → negotiating → recovered | written_off
 */
enum CaseStatus: string
{
    case Open = 'open';
    case EvidenceGathering = 'evidence_gathering';
    case Submitted = 'submitted';
    case Negotiating = 'negotiating';
    case Recovered = 'recovered';
    case WrittenOff = 'written_off';

    public function label(): string
    {
        return __('cases.statuses.'.$this->value);
    }

    public function isClosed(): bool
    {
        return in_array($this, [self::Recovered, self::WrittenOff], true);
    }

    /**
     * @return list<self>
     */
    public function allowedTargets(): array
    {
        return match ($this) {
            self::Open => [self::EvidenceGathering, self::Submitted, self::WrittenOff],
            self::EvidenceGathering => [self::Submitted, self::WrittenOff],
            self::Submitted => [self::Negotiating, self::Recovered, self::WrittenOff],
            self::Negotiating => [self::Submitted, self::Recovered, self::WrittenOff],
            // Reopening a closed case continues the negotiation (e.g. a late payment or a revived dispute).
            self::Recovered, self::WrittenOff => [self::Negotiating],
        };
    }

    /**
     * A reason is recorded for write-offs and reopenings.
     */
    public function requiresReasonFrom(self $from): bool
    {
        return $this === self::WrittenOff || $from->isClosed();
    }
}
