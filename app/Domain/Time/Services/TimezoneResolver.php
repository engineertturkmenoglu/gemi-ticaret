<?php

declare(strict_types=1);

namespace App\Domain\Time\Services;

use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use DateTimeZone;
use Illuminate\Contracts\Auth\Factory as AuthFactory;

/**
 * Display time zone resolution (docs/architecture.md §8). Storage is always UTC.
 *
 *   operational event at a port → port time zone
 *   everything else             → user override → company default → UTC
 */
final readonly class TimezoneResolver
{
    public function __construct(
        private TenantContext $tenant,
        private AuthFactory $auth,
    ) {}

    public function forViewer(?User $user = null, ?Company $company = null): DateTimeZone
    {
        $user ??= $this->currentUser();
        $company ??= $this->tenant->company();

        return $this->first($user?->timezone, $company?->default_timezone);
    }

    /**
     * Operational events (SOF, berthing, discharge) are shown in the local time of the port where
     * they happened, regardless of who is looking.
     */
    public function forPortEvent(?string $portTimezone, ?User $user = null, ?Company $company = null): DateTimeZone
    {
        return $this->isValid($portTimezone)
            ? new DateTimeZone((string) $portTimezone)
            : $this->forViewer($user, $company);
    }

    public function isValid(?string $identifier): bool
    {
        return $identifier !== null && in_array($identifier, DateTimeZone::listIdentifiers(DateTimeZone::ALL), true);
    }

    private function first(?string ...$candidates): DateTimeZone
    {
        foreach ($candidates as $candidate) {
            if ($this->isValid($candidate)) {
                return new DateTimeZone((string) $candidate);
            }
        }

        return new DateTimeZone('UTC');
    }

    private function currentUser(): ?User
    {
        $user = $this->auth->guard()->user();

        return $user instanceof User ? $user : null;
    }
}
