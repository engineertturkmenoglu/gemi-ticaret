<?php

declare(strict_types=1);

namespace App\Domain\Laytime\Exceptions;

use InvalidArgumentException;

/**
 * Something the person supplied with a calculation is not usable — today, the rate it is valued at.
 */
final class InvalidLaytime extends InvalidArgumentException
{
    public function __construct(public readonly string $field, public readonly string $translationKey)
    {
        parent::__construct($translationKey);
    }
}
