<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Domain\Tenancy\Exceptions\TenantContextMissing;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Jobs\ProbeTenantJob;
use Tests\TestCase;

/**
 * Proves tenant context crosses the queue boundary through a real worker, and that a job
 * without a tenant cannot read tenant data.
 */
final class QueuedTenantContextTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database']);
        ProbeTenantJob::$observed = null;
    }

    #[Test]
    public function a_job_runs_on_the_worker_with_the_tenant_it_was_dispatched_in(): void
    {
        $atlas = Company::factory()->create();
        $rival = Company::factory()->create();
        $this->addMember($atlas);
        $this->addMember($rival);
        $this->addMember($rival);

        // Statement form on purpose: PendingDispatch dispatches on destruct, so returning it from
        // an arrow function would dispatch after the tenant context was restored.
        $this->tenant()->runForCompany($atlas, function (): void {
            ProbeTenantJob::dispatch();
        });

        // Nothing of the dispatching process survives into the worker run.
        $this->tenant()->clear();
        Context::flush();

        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1])->assertSuccessful();

        $this->assertNotNull(ProbeTenantJob::$observed);
        $this->assertSame($atlas->id, ProbeTenantJob::$observed['company_id']);
        $this->assertCount(1, ProbeTenantJob::$observed['visible_membership_ids']);
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    #[Test]
    public function a_job_dispatched_without_a_tenant_cannot_read_tenant_data(): void
    {
        $company = Company::factory()->create();
        $this->addMember($company);

        ProbeTenantJob::dispatch();

        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 1]);

        $this->assertNull(ProbeTenantJob::$observed);
        $failed = DB::table('failed_jobs')->sole();
        $this->assertStringContainsString(TenantContextMissing::class, (string) $failed->exception);
    }
}
