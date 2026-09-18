<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Contracts;

use App\Domain\Intelligence\Exceptions\InvalidProposal;

/**
 * Validates and normalises a proposed value for one path, whatever the proposal is about. A value a person
 * types when confirming goes through exactly the same check as the value a model proposed.
 */
interface ProposalSchema
{
    /**
     * @throws InvalidProposal
     */
    public function normalise(string $path, string $value): string;

    public function has(string $path): bool;
}
