<?php

declare(strict_types=1);

namespace App\Domain\Evidence\Exceptions;

use InvalidArgumentException;

final class PhotoRejected extends InvalidArgumentException
{
    public function __construct(public readonly string $translationKey)
    {
        parent::__construct($translationKey);
    }
}
