<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Exceptions;

use LogicException;

/**
 * Raised when tenant-scoped data is touched without a resolved tenant (fail closed, ADR-005).
 */
final class TenantContextMissing extends LogicException
{
    public static function forModel(string $model): self
    {
        return new self("Tenant context is required to access [{$model}]. Resolve a company or use TenantContext::runAsSystem() explicitly.");
    }
}
