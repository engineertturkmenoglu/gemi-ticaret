<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;

final class PrivilegeEscalationAttempt extends AuthorizationException
{
    /**
     * @param  list<string>  $permissions
     */
    public static function for(array $permissions): self
    {
        return new self('Cannot grant permissions you do not hold: '.implode(', ', $permissions));
    }
}
