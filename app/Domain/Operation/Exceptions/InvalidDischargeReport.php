<?php

declare(strict_types=1);

namespace App\Domain\Operation\Exceptions;

use InvalidArgumentException;

final class InvalidDischargeReport extends InvalidArgumentException
{
    public function __construct(public readonly string $field, public readonly string $translationKey)
    {
        parent::__construct($translationKey);
    }
}
