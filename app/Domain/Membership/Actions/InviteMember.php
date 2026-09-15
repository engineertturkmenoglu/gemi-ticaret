<?php

declare(strict_types=1);

namespace App\Domain\Membership\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Membership\Exceptions\MembershipRuleViolation;
use App\Domain\Membership\Notifications\MemberInvitationNotification;
use App\Domain\Membership\Services\MembershipAuthority;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Models\CompanyInvitation;
use App\Models\CompanyMembership;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

final readonly class InviteMember
{
    public function __construct(
        private ConnectionInterface $db,
        private TenantContext $tenant,
        private MembershipAuthority $authority,
        private AuditLogger $audit,
        private Config $config,
    ) {}

    /**
     * @param  list<string>  $roleUlids
     */
    public function __invoke(User $actor, string $email, array $roleUlids): CompanyInvitation
    {
        $company = $this->tenant->requireCompany();
        $email = Str::lower(trim($email));

        $roles = Role::query()->visibleToTenant()->whereIn('ulid', $roleUlids)->with('permissions')->get();
        if ($roles->count() !== count(array_unique($roleUlids)) || $roles->isEmpty()) {
            throw MembershipRuleViolation::roleNotGrantable();
        }
        $this->authority->assertRolesGrantable($actor, $roles, $company);

        $alreadyActive = CompanyMembership::query()
            ->where('status', MembershipStatus::Active)
            ->whereHas('user', fn ($q) => $q->where('email', $email))
            ->exists();
        if ($alreadyActive) {
            throw MembershipRuleViolation::alreadyMember();
        }

        $token = Str::random(64);
        $ttlHours = (int) $this->config->get('cargoflow_members.invitation_ttl_hours', 168);

        $invitation = $this->db->transaction(function () use ($actor, $email, $roles, $token, $ttlHours): CompanyInvitation {
            // A new invitation replaces any pending one for the same address.
            CompanyInvitation::query()->pending()->where('email', $email)->update(['revoked_at' => now()]);

            $invitation = new CompanyInvitation;
            $invitation->forceFill([
                'email' => $email,
                'token_hash' => hash('sha256', $token),
                'role_ids' => $roles->modelKeys(),
                'invited_by_user_id' => $actor->id,
                'expires_at' => now()->addHours($ttlHours),
            ])->save();

            $this->audit->record(AuditEvent::MemberInvited, $invitation, new: [
                'email' => $email,
                'roles' => $roles->map(fn (Role $r): string => $r->name)->values()->all(),
            ], actor: $actor);

            return $invitation;
        });

        $company = $this->tenant->requireCompany();

        Notification::route('mail', $email)->notify(
            (new MemberInvitationNotification(
                companyName: $company->name,
                inviterName: $actor->name,
                acceptUrl: route('invitations.show', ['invitation' => $invitation->ulid, 'token' => $token]),
                expiresInDays: (int) ceil($ttlHours / 24),
            ))->locale($company->default_locale),
        );

        return $invitation;
    }
}
