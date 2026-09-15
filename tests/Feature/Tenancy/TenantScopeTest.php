<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Domain\Tenancy\Exceptions\CrossTenantWriteAttempt;
use App\Domain\Tenancy\Exceptions\TenantContextMissing;
use App\Models\Company;
use App\Models\CompanyMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TenantScopeTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private Company $rival;

    protected function setUp(): void
    {
        parent::setUp();

        $this->atlas = Company::factory()->create(['name' => 'Atlas']);
        $this->rival = Company::factory()->create(['name' => 'Rival']);
        $this->addMember($this->atlas);
        $this->addMember($this->atlas);
        $this->addMember($this->rival);
    }

    #[Test]
    public function querying_tenant_data_without_a_tenant_fails_closed(): void
    {
        $this->expectException(TenantContextMissing::class);

        CompanyMembership::query()->count();
    }

    #[Test]
    public function queries_only_return_rows_of_the_current_company(): void
    {
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $companyIds = CompanyMembership::query()->pluck('company_id')->unique()->values()->all();

            $this->assertSame([$this->atlas->id], $companyIds);
            $this->assertSame(2, CompanyMembership::query()->count());
        });
    }

    #[Test]
    public function a_foreign_tenant_record_is_invisible_by_id_and_ulid(): void
    {
        $foreign = $this->tenant()->runForCompany($this->rival, fn () => CompanyMembership::query()->firstOrFail());

        $this->tenant()->runForCompany($this->atlas, function () use ($foreign): void {
            $this->assertNull(CompanyMembership::query()->find($foreign->id));
            $this->assertNull(CompanyMembership::query()->where('ulid', $foreign->ulid)->first());
            $this->assertFalse(CompanyMembership::query()->whereKey($foreign->id)->exists());
        });
    }

    #[Test]
    public function system_mode_is_an_explicit_opt_out(): void
    {
        $count = $this->tenant()->runAsSystem(fn () => CompanyMembership::query()->count());

        $this->assertSame(3, $count);
        $this->assertFalse($this->tenant()->isSystem());
    }

    #[Test]
    public function creating_stamps_the_company_from_the_context(): void
    {
        $user = User::factory()->create();

        $membership = $this->tenant()->runForCompany($this->atlas, fn () => CompanyMembership::query()->create([
            'user_id' => $user->id,
            'joined_at' => now(),
        ]));

        $this->assertSame($this->atlas->id, $membership->company_id);
    }

    #[Test]
    public function company_id_is_not_mass_assignable(): void
    {
        $user = User::factory()->create();

        // Strict models (non-production) make the attempt loud; in production it is discarded and
        // the company is stamped from the context either way.
        $this->expectException(MassAssignmentException::class);

        $this->tenant()->runForCompany($this->atlas, fn () => CompanyMembership::query()->create([
            'user_id' => $user->id,
            'company_id' => $this->rival->id,
            'joined_at' => now(),
        ]));
    }

    #[Test]
    public function writing_a_record_for_another_company_is_rejected(): void
    {
        $membership = new CompanyMembership(['user_id' => User::factory()->create()->id, 'joined_at' => now()]);
        $membership->company_id = $this->rival->id;

        $this->expectException(CrossTenantWriteAttempt::class);

        $this->tenant()->runForCompany($this->atlas, fn () => $membership->save());
    }

    #[Test]
    public function writing_tenant_data_without_a_tenant_is_rejected(): void
    {
        $this->expectException(TenantContextMissing::class);

        CompanyMembership::query()->create(['user_id' => User::factory()->create()->id, 'joined_at' => now()]);
    }

    #[Test]
    public function moving_a_record_to_another_company_is_rejected(): void
    {
        $this->expectException(CrossTenantWriteAttempt::class);

        $this->tenant()->runForCompany($this->atlas, function (): void {
            $membership = CompanyMembership::query()->firstOrFail();
            $membership->company_id = $this->rival->id;
            $membership->save();
        });
    }

    #[Test]
    public function run_for_company_restores_the_previous_context(): void
    {
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $this->tenant()->runForCompany($this->rival, function (): void {
                $this->assertSame($this->rival->id, $this->tenant()->companyId());
            });

            $this->assertSame($this->atlas->id, $this->tenant()->companyId());
        });

        $this->assertFalse($this->tenant()->hasCompany());
    }
}
