<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Models\Company;
use App\Models\User;

/**
 * Picks the company a user acts for. Every candidate is verified against an active membership
 * in an active company; nothing supplied by the client is trusted (ADR-004).
 */
final class CurrentCompanyResolver
{
    public function resolve(User $user, int|string|null $sessionCompanyId): ?Company
    {
        foreach ([$sessionCompanyId, $user->current_company_id] as $candidate) {
            if (! is_numeric($candidate)) {
                continue;
            }

            $company = $user->accessibleCompanies()->whereKey((int) $candidate)->first();

            if ($company !== null) {
                return $company;
            }
        }

        return $user->accessibleCompanies()->orderBy('companies.name')->first();
    }
}
