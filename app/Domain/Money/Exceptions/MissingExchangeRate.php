<?php

declare(strict_types=1);

namespace App\Domain\Money\Exceptions;

use LogicException;

final class MissingExchangeRate extends LogicException
{
    public static function for(string $from, string $to): self
    {
        return new self("Converting {$from} to {$to} requires an explicit exchange rate with source and date.");
    }
}
