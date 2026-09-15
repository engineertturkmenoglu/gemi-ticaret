<?php

declare(strict_types=1);

namespace App\Domain\Measurement\Exceptions;

use InvalidArgumentException;

final class DimensionMismatch extends InvalidArgumentException
{
    public static function between(string $a, string $b): self
    {
        return new self("Cannot combine a {$a} quantity with a {$b} quantity. Use a domain conversion (density, moisture) instead.");
    }
}
