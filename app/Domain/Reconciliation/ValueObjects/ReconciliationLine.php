<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\ValueObjects;

use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Enums\DataConfidence;

/**
 * One explained step of a reconciliation (e.g. "BL quantity", "draft survey", "moisture deduction").
 */
final readonly class ReconciliationLine
{
    /**
     * @param  list<EvidenceReference>  $evidence
     */
    public function __construct(
        public string $key,
        public Quantity $quantity,
        public DataConfidence $confidence,
        public array $evidence = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'quantity' => $this->quantity->jsonSerialize(),
            'confidence' => $this->confidence->value,
            'evidence' => array_map(static fn (EvidenceReference $e): array => $e->toArray(), $this->evidence),
        ];
    }
}
