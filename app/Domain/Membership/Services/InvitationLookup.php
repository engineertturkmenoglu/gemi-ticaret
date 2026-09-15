<?php

declare(strict_types=1);

namespace App\Domain\Membership\Services;

use App\Models\CompanyInvitation;
use App\Support\Tenancy\TenantContext;

/**
 * Public invitation links are opened before any tenant is known. The lookup is a reviewed
 * system-mode read that requires both the ULID and the matching secret token.
 */
final readonly class InvitationLookup
{
    public function __construct(private TenantContext $tenant) {}

    public function find(string $ulid, ?string $token): ?CompanyInvitation
    {
        if ($token === null || $token === '' || strlen($token) > 128) {
            return null;
        }

        $invitation = $this->tenant->runAsSystem(
            fn () => CompanyInvitation::query()->with(['company', 'invitedBy:id,name'])->where('ulid', $ulid)->first(),
        );

        if ($invitation === null || ! hash_equals($invitation->token_hash, hash('sha256', $token))) {
            return null;
        }

        return $invitation;
    }
}
