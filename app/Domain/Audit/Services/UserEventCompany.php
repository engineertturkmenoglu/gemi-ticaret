<?php

declare(strict_types=1);

namespace App\Domain\Audit\Services;

use App\Http\Middleware\ResolveTenant;
use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy\CurrentCompanyResolver;
use App\Support\Tenancy\TenantContext;

/**
 * Account-level events (login, password change, 2FA) happen outside a resolved tenant. They are
 * recorded on the chain of the company the user is working in, or on the platform chain if none.
 */
final readonly class UserEventCompany
{
    public function __construct(
        private TenantContext $tenant,
        private CurrentCompanyResolver $resolver,
    ) {}

    public function for(User $user): ?Company
    {
        if ($this->tenant->hasCompany()) {
            return $this->tenant->company();
        }

        $request = request();
        $sessionCompany = $request->hasSession() ? $request->session()->get(ResolveTenant::SESSION_KEY) : null;

        return $this->resolver->resolve($user, is_int($sessionCompany) ? $sessionCompany : null);
    }
}
