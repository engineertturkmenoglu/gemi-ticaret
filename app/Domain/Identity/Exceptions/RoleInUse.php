<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use RuntimeException;

final class RoleInUse extends RuntimeException
{
    public function __construct(public readonly int $members)
    {
        parent::__construct("Role is assigned to {$members} member(s).");
    }
}
