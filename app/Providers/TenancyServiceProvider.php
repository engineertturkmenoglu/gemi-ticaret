<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Company;
use App\Support\Tenancy\TenantContext;
use Illuminate\Log\Context\Repository;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\ServiceProvider;

final class TenancyServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        // Queued jobs, notifications and listeners carry the tenant through Laravel's Context,
        // which is serialized into the payload and hydrated on the worker (docs/architecture.md §2).
        Context::hydrated(function (Repository $repository): void {
            $tenant = $this->app->make(TenantContext::class);
            $companyId = $repository->getHidden(TenantContext::CONTEXT_KEY);

            if (! is_int($companyId)) {
                $tenant->clear();

                return;
            }

            $tenant->set(Company::query()->findOrFail($companyId));
        });
    }
}
