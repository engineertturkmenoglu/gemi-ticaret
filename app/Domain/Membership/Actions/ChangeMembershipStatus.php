<?php

declare(strict_types=1);

namespace App\Domain\Membership\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Membership\Exceptions\MembershipRuleViolation;
use App\Domain\Membership\Services\MembershipAuthority;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Models\CompanyMembership;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\ConnectionInterface;

/**
 * Suspension removes access to this company immediately (ResolveTenant re-validates the
 * membership on every request); roles are kept so reactivation restores the previous access.
 */
final readonly class ChangeMembershipStatus
{
    public function __construct(
        private ConnectionInterface $db,
        private TenantContext $tenant,
        private MembershipAuthority $authority,
        private AuditLogger $audit,
    ) {}

    public function __invoke(User $actor, CompanyMembership $membership, MembershipStatus $status): void
    {
        if ($membership->status === $status) {
            return;
        }

        $company = $this->tenant->requireCompany();
        $membership->loadMissing('user');

        if ($status === MembershipStatus::Suspended && $membership->user_id === $actor->id) {
            throw MembershipRuleViolation::cannotSuspendYourself();
        }

        $this->authority->assertCanManage($actor, $membership->user, $company);

        $this->db->transaction(function () use ($actor, $membership, $status, $company): void {
            $previous = $membership->status;
            CompanyMembership::withoutGenericAudit(fn () => $membership->update(['status' => $status]));

            $this->authority->assertAdministrationRetained($company);

            $this->audit->record(
                $status === MembershipStatus::Suspended ? AuditEvent::MemberSuspended : AuditEvent::MemberReactivated,
                $membership,
                ['status' => $previous->value],
                ['status' => $status->value],
                metadata: ['member' => $membership->user->email],
                actor: $actor,
            );
        });
    }
}
