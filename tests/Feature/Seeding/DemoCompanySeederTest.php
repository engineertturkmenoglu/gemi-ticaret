<?php

declare(strict_types=1);

namespace Tests\Feature\Seeding;

use App\Domain\Audit\Services\AuditChainVerifier;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\SystemRole;
use App\Models\AuditChainHead;
use App\Models\Company;
use App\Models\PhotoEvidence;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DemoCompanySeederTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_demo_tenant_is_usable_immediately(): void
    {
        Storage::fake('documents');
        $this->seed(DatabaseSeeder::class);

        $atlas = Company::query()->where('slug', 'atlas-commodities')->sole();
        $users = User::query()->where('email', 'like', '%@atlas-commodities.test')->get();
        $this->assertCount(count(SystemRole::cases()), $users);

        $this->post('/login', ['email' => 'owner@atlas-commodities.test', 'password' => 'password'])->assertRedirect('/dashboard');
        $this->get('/settings/roles')->assertOk();
        $this->post('/logout');

        $field = $users->firstWhere('email', 'field@atlas-commodities.test');
        $this->assertNotNull($field);
        $this->tenant()->runForCompany($atlas, function () use ($field): void {
            $this->assertTrue($field->can(Permission::TripsCapture->value));
            $this->assertFalse($field->can(Permission::FinanceView->value));
        });

        $statuses = $this->tenant()->runForCompany($atlas, fn () => PhotoEvidence::query()->pluck('status')->map(fn ($s) => $s->value)->countBy()->all());
        $this->assertSame(['consistent' => 2, 'partial' => 2, 'review' => 4], collect($statuses)->sortKeys()->all());

        $this->assertTrue(app(AuditChainVerifier::class)->verifyChain(AuditChainHead::keyFor($atlas->id))->valid);
    }
}
