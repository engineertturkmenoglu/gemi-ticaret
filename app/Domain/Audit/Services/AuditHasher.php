<?php

declare(strict_types=1);

namespace App\Domain\Audit\Services;

use App\Domain\Audit\Exceptions\AuditKeyMissing;
use App\Models\AuditLog;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Deterministic canonical form + HMAC of an audit row. Any change to a hashed field (or to the
 * row order of a chain) changes the hash. Do not reorder or rename fields without a migration
 * strategy for existing chains.
 */
final readonly class AuditHasher
{
    public function __construct(private Config $config) {}

    public function currentKeyId(): string
    {
        return (string) $this->config->get('audit.key_id');
    }

    public function hash(AuditLog $log): string
    {
        return hash_hmac('sha256', $this->canonicalize($log), $this->key($log->key_id));
    }

    public function canonicalize(AuditLog $log): string
    {
        $fields = [
            'chain_key' => $log->chain_key,
            'sequence' => (int) $log->sequence,
            'company_id' => $log->company_id,
            'actor_user_id' => $log->actor_user_id,
            'actor_name' => $log->actor_name,
            'event' => $log->event->value,
            'subject_type' => $log->subject_type,
            'subject_id' => $log->subject_id,
            'old_values' => $this->sortRecursive($log->old_values),
            'new_values' => $this->sortRecursive($log->new_values),
            'metadata' => $this->sortRecursive($log->metadata),
            'reason' => $log->reason,
            'ip_address' => $log->ip_address,
            'user_agent' => $log->user_agent,
            'occurred_at' => $log->occurred_at->utc()->format('Y-m-d\TH:i:s.u\Z'),
            'key_id' => $log->key_id,
            'previous_hash' => $log->previous_hash,
        ];

        return json_encode($fields, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR);
    }

    private function key(string $keyId): string
    {
        $key = $this->config->get('audit.keys.'.$keyId);

        if (! is_string($key) || $key === '') {
            throw AuditKeyMissing::for($keyId);
        }

        return $key;
    }

    /**
     * JSON columns do not preserve object key order; canonicalize by sorting keys (lists keep order).
     *
     * @param  array<array-key, mixed>|null  $value
     * @return array<array-key, mixed>|null
     */
    private function sortRecursive(?array $value): ?array
    {
        if ($value === null) {
            return null;
        }

        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $value[$key] = $this->sortRecursive($item);
            }
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return $value;
    }
}
