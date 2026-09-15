<?php

declare(strict_types=1);

namespace App\Domain\Audit\Services;

use App\Domain\Audit\ValueObjects\ChainVerification;
use App\Models\AuditChainHead;
use App\Models\AuditLog;
use App\Support\Tenancy\TenantContext;

final readonly class AuditChainVerifier
{
    public function __construct(
        private AuditHasher $hasher,
        private TenantContext $tenant,
    ) {}

    /**
     * Verifies one stored chain end to end, including that the head matches the last entry
     * (detects truncation of the newest rows).
     */
    public function verifyChain(string $chainKey): ChainVerification
    {
        return $this->tenant->runAsSystem(function () use ($chainKey): ChainVerification {
            $entries = AuditLog::query()->where('chain_key', $chainKey)->lazyById(500);
            $result = $this->verifyEntries($chainKey, $entries);

            if (! $result->valid) {
                return $result;
            }

            $head = AuditChainHead::query()->where('chain_key', $chainKey)->first();
            $lastHash = AuditLog::query()->where('chain_key', $chainKey)->orderByDesc('sequence')->value('hash');

            if ($head !== null && ($head->last_sequence !== $result->checkedEntries || $head->last_hash !== ($lastHash ?? AuditChainHead::GENESIS_HASH))) {
                return ChainVerification::broken($chainKey, $result->checkedEntries, $head->last_sequence, 'chain head does not match the last entry (truncated chain)');
            }

            return $result;
        });
    }

    /**
     * @return list<ChainVerification>
     */
    public function verifyAll(): array
    {
        /** @var list<string> $keys */
        $keys = AuditChainHead::query()->orderBy('chain_key')->pluck('chain_key')->all();

        return array_map(fn (string $key): ChainVerification => $this->verifyChain($key), $keys);
    }

    /**
     * @param  iterable<AuditLog>  $entries  ordered by sequence
     */
    public function verifyEntries(string $chainKey, iterable $entries): ChainVerification
    {
        $expectedSequence = 1;
        $previousHash = AuditChainHead::GENESIS_HASH;
        $checked = 0;

        foreach ($entries as $entry) {
            if ($entry->chain_key !== $chainKey) {
                return ChainVerification::broken($chainKey, $checked, $entry->sequence, 'entry belongs to another chain');
            }

            if ($entry->sequence !== $expectedSequence) {
                return ChainVerification::broken($chainKey, $checked, $expectedSequence, 'missing or reordered entry');
            }

            if (! hash_equals($previousHash, $entry->previous_hash)) {
                return ChainVerification::broken($chainKey, $checked, $entry->sequence, 'previous hash mismatch');
            }

            if (! hash_equals($this->hasher->hash($entry), $entry->hash)) {
                return ChainVerification::broken($chainKey, $checked, $entry->sequence, 'content hash mismatch (entry altered)');
            }

            $previousHash = $entry->hash;
            $expectedSequence++;
            $checked++;
        }

        return ChainVerification::valid($chainKey, $checked);
    }
}
