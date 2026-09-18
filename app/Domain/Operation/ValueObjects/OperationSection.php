<?php

declare(strict_types=1);

namespace App\Domain\Operation\ValueObjects;

/**
 * One place you can go from an operation: its label, where it goes, and how much is waiting there.
 */
final readonly class OperationSection
{
    public function __construct(
        public string $key,
        public string $label,
        public string $url,
        public ?int $count = null,
        /** A count that should be read as something to deal with, not just a total. */
        public bool $attention = false,
    ) {}
}
