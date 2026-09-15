<?php

declare(strict_types=1);

namespace Tests\Fixtures\Jobs;

use App\Models\CompanyMembership;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Records what a queued job observes about tenancy when it runs on a worker.
 */
final class ProbeTenantJob implements ShouldQueue
{
    use Queueable;

    /** @var array{company_id: int|null, visible_membership_ids: list<int>}|null */
    public static ?array $observed = null;

    public function handle(TenantContext $tenant): void
    {
        self::$observed = [
            'company_id' => $tenant->companyId(),
            'visible_membership_ids' => CompanyMembership::query()->pluck('id')->all(),
        ];
    }
}
