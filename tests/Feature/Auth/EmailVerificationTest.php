<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Domain\Audit\Enums\AuditEvent;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\URL;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_signed_link_verifies_the_email_and_is_audited(): void
    {
        $company = Company::factory()->create();
        $user = $this->addMember($company, User::factory()->unverified()->create());

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]);

        $this->actingAs($user)->get($url)->assertRedirect('/dashboard?verified=1');

        $this->assertTrue($user->fresh()?->hasVerifiedEmail());
        $this->assertSame($company->id, $this->auditEntries(AuditEvent::AuthEmailVerified)->sole()->company_id);
    }

    #[Test]
    public function a_link_with_the_wrong_hash_does_not_verify(): void
    {
        $user = User::factory()->unverified()->create();

        $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1('other@example.com')]);

        $this->actingAs($user)->get($url)->assertForbidden();
        $this->assertFalse($user->fresh()?->hasVerifiedEmail());
    }
}
