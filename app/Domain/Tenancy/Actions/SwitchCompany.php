<?php

declare(strict_types=1);

namespace App\Domain\Tenancy\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Http\Middleware\ResolveTenant;
use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Session\Session;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final readonly class SwitchCompany
{
    public function __construct(
        private TenantContext $context,
        private AuditLogger $audit,
    ) {}

    /**
     * @throws ModelNotFoundException when the user has no active membership (404, no existence oracle)
     */
    public function __invoke(User $user, string $companyUlid, Session $session): Company
    {
        /** @var Company $company */
        $company = $user->accessibleCompanies()->where('companies.ulid', $companyUlid)->firstOrFail();

        $session->put(ResolveTenant::SESSION_KEY, $company->getKey());
        $user->forceFill(['current_company_id' => $company->getKey()])->saveQuietly();
        $this->context->set($company);
        $this->audit->record(AuditEvent::CompanySwitched, $company, actor: $user);

        return $company;
    }
}
