<?php

declare(strict_types=1);

namespace App\Domain\Anomaly\Enums;

enum AnomalySeverity: string
{
    case Low = 'low';
    case Medium = 'medium';
    case High = 'high';
    case Critical = 'critical';

    public function rank(): int
    {
        return match ($this) {
            self::Low => 1,
            self::Medium => 2,
            self::High => 3,
            self::Critical => 4,
        };
    }

    public function label(): string
    {
        return __('anomalies.severities.'.$this->value);
    }
}
