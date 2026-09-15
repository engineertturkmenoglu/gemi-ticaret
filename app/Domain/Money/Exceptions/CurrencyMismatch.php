<?php

declare(strict_types=1);

namespace App\Domain\Money\Exceptions;

use InvalidArgumentException;

final class CurrencyMismatch extends InvalidArgumentException
{
    public static function between(string $a, string $b): self
    {
        return new self("Cannot combine {$a} and {$b} without an explicit exchange rate.");
    }
}
