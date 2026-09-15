<?php

declare(strict_types=1);

namespace App\Domain\Laytime\Exceptions;

use RuntimeException;

final class LaytimeNotPossible extends RuntimeException
{
    /**
     * @param  list<string>  $missing  keys under laytime.missing.*
     */
    public function __construct(public readonly array $missing)
    {
        parent::__construct('Laytime cannot be calculated: '.implode(', ', $missing));
    }
}
