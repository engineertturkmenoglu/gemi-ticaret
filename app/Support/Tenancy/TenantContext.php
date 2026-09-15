<?php

declare(strict_types=1);

namespace App\Support\Tenancy;

use App\Domain\Tenancy\Exceptions\TenantContextMissing;
use App\Models\Company;
use Illuminate\Support\Facades\Context;

/**
 * The single source of truth for "which company is this code acting for".
 *
 * Request/job scoped (registered with app()->scoped()). Resolved server-side only:
 * by ResolveTenant for HTTP requests, by the queue Context hydration hook for jobs,
 * or explicitly by console/platform code. See docs/architecture.md §2.
 */
final class TenantContext
{
    public const string CONTEXT_KEY = 'tenant.company_id';

    private ?Company $company = null;

    private int $systemDepth = 0;

    public function set(Company $company): void
    {
        $this->company = $company;
        // Hidden context is serialized into every queued job payload and restored on the worker.
        Context::addHidden(self::CONTEXT_KEY, $company->getKey());
    }

    public function clear(): void
    {
        $this->company = null;
        Context::forgetHidden(self::CONTEXT_KEY);
    }

    public function company(): ?Company
    {
        return $this->company;
    }

    public function companyId(): ?int
    {
        return $this->company?->getKey();
    }

    public function hasCompany(): bool
    {
        return $this->company !== null;
    }

    public function requireCompany(): Company
    {
        return $this->company ?? throw new TenantContextMissing('Tenant context is required.');
    }

    public function requireCompanyId(string $for = 'tenant data'): int
    {
        return $this->companyId() ?? throw TenantContextMissing::forModel($for);
    }

    /**
     * True while platform code runs with tenant scoping deliberately disabled.
     */
    public function isSystem(): bool
    {
        return $this->systemDepth > 0;
    }

    /**
     * Run platform-level code that must see across tenants (seeders, maintenance, audit verify).
     * Every call site is a reviewed exception to tenant isolation.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runAsSystem(callable $callback): mixed
    {
        $this->systemDepth++;

        try {
            return $callback();
        } finally {
            $this->systemDepth--;
        }
    }

    /**
     * Run code for a specific company, restoring the previous context afterwards.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function runForCompany(Company $company, callable $callback): mixed
    {
        $previous = $this->company;
        $previousSystemDepth = $this->systemDepth;
        $this->systemDepth = 0;
        $this->set($company);

        try {
            return $callback();
        } finally {
            $this->systemDepth = $previousSystemDepth;
            $previous !== null ? $this->set($previous) : $this->clear();
        }
    }
}
