<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\BulkWeight;

use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\ValueObjects\EvidenceReference;

/**
 * One non-cancelled transport leg with its current port and (when delivered) destination net figures.
 */
final readonly class LegInput
{
    public function __construct(
        public EvidenceReference $leg,
        public int $sequence,
        public string $vehicle,
        public Quantity $portNet,
        public DataConfidence $portConfidence,
        public ?Quantity $destinationNet = null,
        public ?DataConfidence $destinationConfidence = null,
    ) {}

    public function isDelivered(): bool
    {
        return $this->destinationNet !== null;
    }

    /**
     * @return list<string|null>
     */
    public function canonical(): array
    {
        return [$this->leg->ulid, $this->portNet->toStorage(), $this->portConfidence->value, $this->destinationNet?->toStorage(), $this->destinationConfidence?->value];
    }
}
