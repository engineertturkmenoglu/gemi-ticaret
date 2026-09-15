<?php

declare(strict_types=1);

namespace App\Domain\Cargo\Exceptions;

use InvalidArgumentException;

final class InvalidCargoDefinition extends InvalidArgumentException
{
    public function __construct(public readonly string $field, public readonly string $translationKey)
    {
        parent::__construct($translationKey);
    }
}
