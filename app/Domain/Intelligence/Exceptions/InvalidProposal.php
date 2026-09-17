<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Exceptions;

use RuntimeException;

final class InvalidProposal extends RuntimeException
{
    public function __construct(public readonly string $field, public readonly string $translationKey)
    {
        parent::__construct($translationKey);
    }
}
