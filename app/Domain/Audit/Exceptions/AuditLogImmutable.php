<?php

declare(strict_types=1);

namespace App\Domain\Audit\Exceptions;

use LogicException;

final class AuditLogImmutable extends LogicException
{
    public static function make(): self
    {
        return new self('Audit log entries are append-only and cannot be modified or deleted.');
    }
}
