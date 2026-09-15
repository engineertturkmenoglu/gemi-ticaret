<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\BulkWeight;

use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\ValueObjects\EvidenceReference;

/**
 * A vessel-level figure as a calculator sees it: quantity (wet for weights), optional wet-basis
 * moisture, and damaged units for tallies.
 */
final readonly class FigureInput
{
    /**
     * @param  list<EvidenceReference>  $evidence
     */
    public function __construct(
        public Quantity $quantity,
        public DataConfidence $confidence,
        public ?string $moisturePct = null,
        public array $evidence = [],
        public ?Quantity $damaged = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function canonical(): array
    {
        return [
            'q' => $this->quantity->toStorage(),
            'c' => $this->confidence->value,
            'm' => $this->moisturePct,
            'e' => array_map(fn (EvidenceReference $e) => $e->type.':'.$e->ulid, $this->evidence),
            'd' => $this->damaged?->toStorage(),
        ];
    }
}
