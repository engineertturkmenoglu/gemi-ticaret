<?php

declare(strict_types=1);

namespace App\Domain\Audit\Services;

use App\Domain\Audit\Enums\AuditEvent;
use App\Models\AuditChainHead;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * The only writer of audit_logs. Appends to the per-company hash chain inside a transaction that
 * row-locks the chain head, so an entry exists if and only if the surrounding change committed.
 */
final readonly class AuditLogger
{
    public function __construct(
        private TenantContext $tenant,
        private AuditHasher $hasher,
        private ConnectionInterface $db,
        private AuthFactory $auth,
        private Config $config,
    ) {}

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>  $metadata
     * @param  Company|null  $company  explicit chain owner; defaults to the tenant context (null = platform chain)
     * @param  User|null  $actor  defaults to the authenticated user, if any
     */
    public function record(
        AuditEvent $event,
        ?Model $subject = null,
        array $old = [],
        array $new = [],
        array $metadata = [],
        ?string $reason = null,
        ?Company $company = null,
        ?User $actor = null,
    ): AuditLog {
        $companyId = $company?->getKey() ?? $this->tenant->companyId();
        $actor ??= $this->currentUser();
        $chainKey = AuditChainHead::keyFor($companyId);
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        return $this->db->transaction(function () use ($event, $subject, $old, $new, $metadata, $reason, $companyId, $actor, $chainKey, $request): AuditLog {
            $head = $this->lockHead($chainKey);

            $log = new AuditLog;
            $log->forceFill([
                'ulid' => (string) Str::ulid(),
                'company_id' => $companyId,
                'chain_key' => $chainKey,
                'sequence' => $head->last_sequence + 1,
                'actor_user_id' => $actor?->getKey(),
                'actor_name' => $actor?->name,
                'event' => $event,
                'subject_type' => $subject?->getMorphClass(),
                'subject_id' => $subject?->getKey(),
                'old_values' => $this->redact($old) ?: null,
                'new_values' => $this->redact($new) ?: null,
                'metadata' => $metadata ?: null,
                'reason' => $reason,
                'ip_address' => $request instanceof Request ? $request->ip() : null,
                'user_agent' => $request instanceof Request ? Str::limit((string) $request->userAgent(), 509) : null,
                'occurred_at' => CarbonImmutable::now('UTC'),
                'key_id' => $this->hasher->currentKeyId(),
                'previous_hash' => $head->last_hash,
            ]);
            $log->forceFill(['hash' => $this->hasher->hash($log)]);

            $this->tenant->runAsSystem(fn () => $log->save());

            $head->forceFill(['last_sequence' => $log->sequence, 'last_hash' => $log->hash])->save();

            return $log;
        });
    }

    private function lockHead(string $chainKey): AuditChainHead
    {
        // insertOrIgnore makes first-write races safe; the row lock serializes appends per chain.
        AuditChainHead::query()->insertOrIgnore([
            'chain_key' => $chainKey,
            'last_sequence' => 0,
            'last_hash' => AuditChainHead::GENESIS_HASH,
            'updated_at' => now(),
        ]);

        return AuditChainHead::query()->where('chain_key', $chainKey)->lockForUpdate()->firstOrFail();
    }

    private function currentUser(): ?User
    {
        $user = $this->auth->guard()->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return array<string, mixed>
     */
    private function redact(array $values): array
    {
        /** @var list<string> $redacted */
        $redacted = $this->config->get('audit.redacted_attributes', []);

        foreach ($redacted as $attribute) {
            if (array_key_exists($attribute, $values)) {
                $values[$attribute] = '[redacted]';
            }
        }

        return $values;
    }
}
