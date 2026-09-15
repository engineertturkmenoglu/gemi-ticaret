<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Strategies\BulkWeight;

/**
 * The record a non-measurement input came from (contract, tolerance profile), for hashing and display.
 */
final readonly class EvidenceSource
{
    public function __construct(
        public string $type,
        public string $ulid,
        public string $label,
    ) {}
}
