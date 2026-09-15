<?php

declare(strict_types=1);

namespace App\Domain\Laytime\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Laytime\Exceptions\InvalidLaytimeOverride;
use App\Models\LaytimeOverride;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

final readonly class RevokeLaytimeOverride
{
    public function __construct(
        private ConnectionInterface $db,
        private AuditLogger $audit,
    ) {}

    public function __invoke(User $actor, LaytimeOverride $override, string $reason): LaytimeOverride
    {
        $reason = trim($reason);
        if (mb_strlen($reason) < 5) {
            throw new InvalidLaytimeOverride('reason', 'laytime.errors.reason_required');
        }

        return $this->db->transaction(function () use ($actor, $override, $reason): LaytimeOverride {
            $locked = LaytimeOverride::query()->whereKey($override->id)->lockForUpdate()->firstOrFail();
            if ($locked->revoked_at !== null) {
                throw new InvalidLaytimeOverride('override', 'laytime.errors.already_revoked');
            }

            LaytimeOverride::withoutGenericAudit(fn () => $locked->forceFill(['revoked_at' => CarbonImmutable::now('UTC'), 'revoked_by_user_id' => $actor->id, 'revoke_reason' => $reason])->save());
            $this->audit->record(AuditEvent::LaytimeOverrideRevoked, $locked, $locked->new_value, $locked->old_value ?? [], metadata: ['field' => $locked->field->value], reason: $reason, actor: $actor);

            return $locked;
        });
    }
}
