<?php

declare(strict_types=1);

namespace App\Domain\Operation\Services;

use App\Models\CompanySequence;
use Illuminate\Database\ConnectionInterface;

/**
 * Gapless, per-company counters. Must be called inside the transaction that uses the number so a
 * rollback releases it.
 */
final readonly class CompanySequenceGenerator
{
    public function __construct(private ConnectionInterface $db) {}

    public function next(string $key): int
    {
        if ($this->db->transactionLevel() === 0) {
            throw new \LogicException('Sequence numbers must be drawn inside a transaction.');
        }

        $sequence = CompanySequence::query()->where('sequence_key', $key)->lockForUpdate()->first();

        if ($sequence === null) {
            $sequence = new CompanySequence;
            $sequence->forceFill(['sequence_key' => $key, 'next_value' => 1])->save();
            $sequence = CompanySequence::query()->whereKey($sequence->id)->lockForUpdate()->firstOrFail();
        }

        $value = $sequence->next_value;
        $sequence->forceFill(['next_value' => $value + 1])->save();

        return $value;
    }
}
