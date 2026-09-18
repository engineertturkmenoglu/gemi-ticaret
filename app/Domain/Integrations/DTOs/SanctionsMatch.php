<?php

declare(strict_types=1);

namespace App\Domain\Integrations\DTOs;

/**
 * One entry a screening matched, with the reason it matched. A match is evidence for a person to weigh, never
 * a verdict: the system records it and asks, it never blocks.
 */
final readonly class SanctionsMatch
{
    public function __construct(
        public string $name,
        public string $list,
        public string $reason,
        public ?string $identifier = null,
        public ?string $programme = null,
    ) {}

    /**
     * @return array<string, string|null>
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'list' => $this->list, 'reason' => $this->reason, 'identifier' => $this->identifier, 'programme' => $this->programme];
    }
}
