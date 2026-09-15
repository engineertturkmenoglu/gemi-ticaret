<?php

declare(strict_types=1);

namespace App\Domain\Membership\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Membership\Exceptions\MembershipRuleViolation;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Models\Company;
use App\Models\CompanyInvitation;
use App\Models\CompanyMembership;
use App\Models\Role;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;

final readonly class AcceptInvitation
{
    public function __construct(
        private ConnectionInterface $db,
        private TenantContext $tenant,
        private AuditLogger $audit,
    ) {}

    public function __invoke(CompanyInvitation $invitation, User $user): Company
    {
        if (mb_strtolower($user->email) !== $invitation->email) {
            throw MembershipRuleViolation::invitationForAnotherEmail();
        }

        /** @var Company $company */
        $company = $this->tenant->runAsSystem(fn () => Company::query()->findOrFail($invitation->company_id));

        return $this->tenant->runForCompany($company, fn (): Company => $this->db->transaction(function () use ($invitation, $user, $company): Company {
            $locked = CompanyInvitation::query()->whereKey($invitation->id)->lockForUpdate()->firstOrFail();

            if (! $locked->isPending()) {
                throw MembershipRuleViolation::invitationUnusable();
            }

            $membership = CompanyMembership::query()->where('user_id', $user->id)->first();

            if ($membership === null) {
                CompanyMembership::query()->create([
                    'user_id' => $user->id,
                    'status' => MembershipStatus::Active,
                    'joined_at' => now(),
                ]);
            } elseif ($membership->status !== MembershipStatus::Active) {
                $membership->update(['status' => MembershipStatus::Active]);
            }

            $roles = Role::query()->visibleToTenant()->whereIn('id', $locked->role_ids)->get();
            $user->unsetRelation('roles');
            $user->assignRole($roles);

            if ($user->email_verified_at === null) {
                // The emailed secret proves control of the address.
                $user->forceFill(['email_verified_at' => now()])->save();
            }

            $locked->forceFill(['accepted_at' => now(), 'accepted_user_id' => $user->id])->save();

            $this->audit->record(AuditEvent::InvitationAccepted, $locked, new: [
                'email' => $locked->email,
                'roles' => $roles->map(fn (Role $r): string => $r->name)->values()->all(),
            ], company: $company, actor: $user);

            return $company;
        }));
    }
}
