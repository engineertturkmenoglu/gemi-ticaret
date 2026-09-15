<?php

declare(strict_types=1);

namespace App\Domain\Audit\ValueObjects;

final readonly class ChainVerification
{
    public function __construct(
        public string $chainKey,
        public int $checkedEntries,
        public bool $valid,
        public ?int $brokenAtSequence = null,
        public ?string $problem = null,
    ) {}

    public static function valid(string $chainKey, int $checked): self
    {
        return new self($chainKey, $checked, true);
    }

    public static function broken(string $chainKey, int $checked, int $sequence, string $problem): self
    {
        return new self($chainKey, $checked, false, $sequence, $problem);
    }
}
