<?php

declare(strict_types=1);

namespace Tests\Feature\Tenancy;

use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Http\Middleware\ResolveTenant;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class ResolveTenantTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_member_works_inside_their_company(): void
    {
        [$company, $user] = $this->companyWithMember();

        $this->actingAs($user)->get('/dashboard')
            ->assertOk()
            ->assertSee($company->name)
            ->assertSessionHas(ResolveTenant::SESSION_KEY, $company->id);

        $this->assertSame($company->id, $user->fresh()?->current_company_id);
    }

    #[Test]
    public function a_user_without_membership_gets_no_tenant(): void
    {
        $this->actingAs(User::factory()->create())->get('/dashboard')
            ->assertRedirect(route('tenancy.no-access'));
    }

    #[Test]
    public function json_requests_without_membership_are_forbidden(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/dashboard')->assertForbidden();
    }

    #[Test]
    public function a_suspended_membership_grants_nothing_even_if_the_session_points_to_it(): void
    {
        $company = Company::factory()->create();
        $user = $this->addMember($company, status: MembershipStatus::Suspended);

        $this->actingAs($user)
            ->withSession([ResolveTenant::SESSION_KEY => $company->id])
            ->get('/dashboard')
            ->assertRedirect(route('tenancy.no-access'))
            ->assertSessionMissing(ResolveTenant::SESSION_KEY);
    }

    #[Test]
    public function a_suspended_company_is_not_resolvable(): void
    {
        $company = Company::factory()->suspended()->create();
        $user = $this->addMember($company);

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('tenancy.no-access'));
    }

    #[Test]
    public function a_session_pointing_to_a_foreign_company_falls_back_to_the_users_own_company(): void
    {
        [$own, $user] = $this->companyWithMember();
        $foreign = Company::factory()->create(['name' => 'Foreign Secret Trading']);

        $this->actingAs($user)
            ->withSession([ResolveTenant::SESSION_KEY => $foreign->id])
            ->get('/dashboard')
            ->assertOk()
            ->assertSee($own->name)
            ->assertDontSee($foreign->name)
            ->assertSessionHas(ResolveTenant::SESSION_KEY, $own->id);
    }

    #[Test]
    public function a_stale_current_company_id_on_the_user_is_ignored(): void
    {
        [$own, $user] = $this->companyWithMember();
        $foreign = Company::factory()->create(['name' => 'Foreign Secret Trading']);
        $user->forceFill(['current_company_id' => $foreign->id])->save();

        $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee($own->name)->assertDontSee($foreign->name);
        $this->assertSame($own->id, $user->fresh()?->current_company_id);
    }

    #[Test]
    public function company_id_from_the_browser_is_never_used(): void
    {
        [$own, $user] = $this->companyWithMember();
        $foreign = Company::factory()->create(['name' => 'Foreign Secret Trading']);

        $this->actingAs($user)
            ->get('/dashboard?company_id='.$foreign->id.'&company='.$foreign->ulid)
            ->assertOk()
            ->assertSee($own->name)
            ->assertDontSee($foreign->name);
    }

    #[Test]
    public function a_member_of_several_companies_can_switch_between_them(): void
    {
        [$first, $user] = $this->companyWithMember();
        $second = Company::factory()->create();
        $this->addMember($second, $user);

        $this->actingAs($user)
            ->withSession([ResolveTenant::SESSION_KEY => $first->id])
            ->post(route('companies.switch'), ['company' => $second->ulid])
            ->assertRedirect(route('dashboard'))
            ->assertSessionHas(ResolveTenant::SESSION_KEY, $second->id);

        $this->get('/dashboard')->assertOk()->assertSee($second->name);
        $this->assertSame($second->id, $user->fresh()?->current_company_id);
    }

    #[Test]
    public function switching_to_a_company_without_membership_is_not_found(): void
    {
        [$own, $user] = $this->companyWithMember();
        $foreign = Company::factory()->create();

        $this->actingAs($user)
            ->post(route('companies.switch'), ['company' => $foreign->ulid])
            ->assertNotFound();

        $this->get('/dashboard')->assertSee($own->name);
    }

    #[Test]
    public function switching_to_a_company_with_suspended_membership_is_not_found(): void
    {
        [, $user] = $this->companyWithMember();
        $suspended = Company::factory()->create();
        $this->addMember($suspended, $user, MembershipStatus::Suspended);

        $this->actingAs($user)->post(route('companies.switch'), ['company' => $suspended->ulid])->assertNotFound();
    }
}
