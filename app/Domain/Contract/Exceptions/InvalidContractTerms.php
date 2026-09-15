<?php

declare(strict_types=1);

namespace App\Domain\Contract\Exceptions;

use InvalidArgumentException;

final class InvalidContractTerms extends InvalidArgumentException
{
    /**
     * @param  array<string, string>  $replace
     */
    public function __construct(public readonly string $field, public readonly string $translationKey, public readonly array $replace = [])
    {
        parent::__construct($translationKey);
    }
}
