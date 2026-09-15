<?php

declare(strict_types=1);

namespace App\Domain\Audit\Exceptions;

use RuntimeException;

final class AuditKeyMissing extends RuntimeException
{
    public static function for(string $keyId): self
    {
        return new self("No audit HMAC key configured for key id [{$keyId}]. Set AUDIT_HMAC_KEY.");
    }
}
