<?php

declare(strict_types=1);

namespace Tests\Feature\Audit;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Identity\Enums\SystemRole;
use App\Models\AuditChainHead;
use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class AuditViewerTest extends TestCase
{
    use RefreshDatabase;

    private function record(Company $company, AuditEvent $event, array $new = []): void
    {
        $this->tenant()->runForCompany($company, fn () => app(AuditLogger::class)->record($event, new: $new));
    }

    #[Test]
    public function auditors_see_their_company_entries_with_changes(): void
    {
        $atlas = Company::factory()->create(['default_timezone' => 'Europe/Istanbul']);
        $auditor = $this->memberWithRole($atlas, SystemRole::Auditor);
        $this->record($atlas, AuditEvent::RoleCreated, ['name' => 'Night planner']);

        $this->actingAs($auditor)->get('/settings/audit')
            ->assertOk()
            ->assertSee(AuditEvent::RoleCreated->label())
            ->assertSee('Night planner')
            ->assertSee('GMT+03:00');
    }

    #[Test]
    public function other_companies_entries_are_never_listed(): void
    {
        $atlas = Company::factory()->create();
        $rival = Company::factory()->create();
        $auditor = $this->memberWithRole($atlas, SystemRole::Auditor);
        $this->record($rival, AuditEvent::RoleCreated, ['name' => 'Rival secret desk']);

        $this->actingAs($auditor)->get('/settings/audit')->assertOk()->assertDontSee('Rival secret desk');
        $this->actingAs($auditor)->get('/settings/audit?event=role.created')->assertOk()->assertDontSee('Rival secret desk');
    }

    #[Test]
    public function entries_can_be_filtered_by_event(): void
    {
        $atlas = Company::factory()->create();
        $owner = $this->memberWithRole($atlas, SystemRole::Owner);
        $this->record($atlas, AuditEvent::RoleCreated, ['name' => 'Created one']);
        $this->record($atlas, AuditEvent::RoleDeleted, ['name' => 'Deleted one']);

        $this->actingAs($owner)->get('/settings/audit?event=role.deleted')
            ->assertOk()->assertSee('Deleted one')->assertDontSee('Created one');

        $this->actingAs($owner)->get('/settings/audit?event=not.an.event')->assertSessionHasErrors('event');
    }

    #[Test]
    public function members_without_audit_permission_are_forbidden(): void
    {
        $atlas = Company::factory()->create();
        $finance = $this->memberWithRole($atlas, SystemRole::FinanceManager);

        $this->actingAs($finance)->get('/settings/audit')->assertForbidden();
        $this->actingAs($finance)->post('/settings/audit/verify')->assertForbidden();
    }

    #[Test]
    public function integrity_can_be_verified_from_the_ui(): void
    {
        $atlas = Company::factory()->create();
        $owner = $this->memberWithRole($atlas, SystemRole::Owner);
        $this->record($atlas, AuditEvent::RoleCreated);

        $this->actingAs($owner)->post('/settings/audit/verify')
            ->assertRedirect('/settings/audit')
            ->assertSessionHas('status');

        DB::table('audit_chain_heads')->where('chain_key', AuditChainHead::keyFor($atlas->id))->increment('last_sequence');

        $this->actingAs($owner)->post('/settings/audit/verify')->assertSessionHas('chain_error');
    }

    #[Test]
    public function the_list_is_paginated(): void
    {
        $atlas = Company::factory()->create();
        $owner = $this->memberWithRole($atlas, SystemRole::Owner);
        for ($i = 0; $i < 30; $i++) {
            $this->record($atlas, AuditEvent::RoleUpdated, ['n' => (string) $i]);
        }

        $this->actingAs($owner)->get('/settings/audit')->assertOk()->assertSee('cursor=', false);
    }
}
