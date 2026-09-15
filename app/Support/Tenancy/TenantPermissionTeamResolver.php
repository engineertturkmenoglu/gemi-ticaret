<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use Illuminate\Database\Eloquent\Model;
use LogicException;
use Spatie\Permission\Contracts\PermissionsTeamResolver;

/**
 * Spatie's "team" is always the tenant from TenantContext, so permission checks can never be
 * evaluated for a company other than the one the request/job acts for (ADR-007).
 */
final class TenantPermissionTeamResolver implements PermissionsTeamResolver
{
    public function getPermissionsTeamId(): ?int
    {
        return app(TenantContext::class)->companyId();
    }

    public function setPermissionsTeamId(int|string|Model|null $id): void
    {
        $id = $id instanceof Model ? $id->getKey() : $id;

        // Octane resets pass null; matching ids are harmless. Anything else would desync the tenant.
        if ($id === null || (int) $id === $this->getPermissionsTeamId()) {
            return;
        }

        throw new LogicException('Set the tenant through TenantContext, not setPermissionsTeamId().');
    }
}
