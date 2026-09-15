<?php

declare(strict_types=1);

namespace App\Domain\Membership\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Models\CompanyInvitation;
use App\Models\User;
use Illuminate\Database\ConnectionInterface;

final readonly class RevokeInvitation
{
    public function __construct(
        private ConnectionInterface $db,
        private AuditLogger $audit,
    ) {}

    public function __invoke(User $actor, CompanyInvitation $invitation): void
    {
        if (! $invitation->isPending()) {
            return;
        }

        $this->db->transaction(function () use ($actor, $invitation): void {
            $invitation->forceFill(['revoked_at' => now()])->save();
            $this->audit->record(AuditEvent::InvitationRevoked, $invitation, old: ['email' => $invitation->email], actor: $actor);
        });
    }
}
