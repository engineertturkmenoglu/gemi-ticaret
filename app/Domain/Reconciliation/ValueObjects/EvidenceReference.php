<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\ValueObjects;

/**
 * Points a figure to the record that proves it (measurement event, document, survey report…).
 * Uses the morph alias and the external ULID so it can be serialized and drilled into.
 */
final readonly class EvidenceReference
{
    public function __construct(
        public string $type,
        public string $ulid,
    ) {}

    /**
     * @return array{type: string, id: string}
     */
    public function toArray(): array
    {
        return ['type' => $this->type, 'id' => $this->ulid];
    }
}
