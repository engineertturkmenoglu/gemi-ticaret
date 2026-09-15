<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Audit\Services\AuditChainVerifier;
use App\Domain\Audit\ValueObjects\ChainVerification;
use App\Models\AuditChainHead;
use App\Models\Company;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

#[Signature('cargoflow:audit-verify {--company= : ULID of a single company chain} {--platform : Verify only the platform chain}')]
#[Description('Recompute the tamper-evident audit hash chains and report the first broken link')]
final class VerifyAuditChainCommand extends Command
{
    public function handle(AuditChainVerifier $verifier): int
    {
        $results = match (true) {
            $this->option('platform') === true => [$verifier->verifyChain(AuditChainHead::PLATFORM_CHAIN)],
            is_string($this->option('company')) => [$verifier->verifyChain(
                AuditChainHead::keyFor(Company::query()->where('ulid', $this->option('company'))->firstOrFail()->id),
            )],
            default => $verifier->verifyAll(),
        };

        $this->table(
            ['Chain', 'Entries', 'Status', 'Problem'],
            array_map(static fn (ChainVerification $r): array => [
                $r->chainKey,
                $r->checkedEntries,
                $r->valid ? 'OK' : 'BROKEN at #'.$r->brokenAtSequence,
                $r->problem ?? '',
            ], $results),
        );

        $broken = array_filter($results, static fn (ChainVerification $r): bool => ! $r->valid);

        foreach ($broken as $result) {
            Log::critical('Audit chain verification failed', [
                'chain' => $result->chainKey,
                'sequence' => $result->brokenAtSequence,
                'problem' => $result->problem,
            ]);
        }

        return $broken === [] ? self::SUCCESS : self::FAILURE;
    }
}
