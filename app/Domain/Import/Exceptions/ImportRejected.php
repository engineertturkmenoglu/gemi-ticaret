<?php

declare(strict_types=1);

namespace App\Domain\Import\Exceptions;

use RuntimeException;

final class ImportRejected extends RuntimeException
{
    /**
     * @param  array<string, string|int>  $replace
     */
    public function __construct(public readonly string $field, public readonly string $translationKey, public readonly array $replace = [])
    {
        parent::__construct($translationKey);
    }
}
