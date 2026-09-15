<?php

declare(strict_types=1);

namespace App\Domain\Document\Exceptions;

use RuntimeException;

final class DocumentRejected extends RuntimeException
{
    public function __construct(public readonly string $translationKey)
    {
        parent::__construct($translationKey);
    }
}
