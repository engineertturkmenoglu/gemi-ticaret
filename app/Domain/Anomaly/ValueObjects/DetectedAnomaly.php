<?php

declare(strict_types=1);

namespace App\Domain\Anomaly\ValueObjects;

use App\Domain\Anomaly\Enums\AnomalyRule;
use App\Domain\Anomaly\Enums\AnomalySeverity;
use App\Domain\Measurement\ValueObjects\Quantity;

/**
 * One rule firing on one subject during detection. Context values are locale-neutral strings:
 * keys ending in _kg, _pct, _hours or _count are formatted for display.
 */
final readonly class DetectedAnomaly
{
    /**
     * @param  array<string, string|int>  $context
     */
    public function __construct(
        public AnomalyRule $rule,
        public string $subjectType,
        public int $subjectId,
        public AnomalySeverity $severity,
        public array $context = [],
        public ?Quantity $quantity = null,
    ) {}

    public function dedupeKey(): string
    {
        return hash('sha256', $this->rule->value.'|'.$this->subjectType.'|'.$this->subjectId);
    }
}
