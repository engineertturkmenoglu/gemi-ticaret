<?php

declare(strict_types=1);

namespace App\Domain\Import\Actions;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Exceptions\ImportRejected;
use App\Jobs\CommitTripImport;
use App\Models\ImportBatch;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Hands the valid rows of a previewed import to the queue. Safe against double submission: only a
 * validated batch can be queued, under a row lock.
 */
final readonly class QueueTripImport
{
    public function __construct(
        private ConnectionInterface $db,
        private AuditLogger $audit,
    ) {}

    public function __invoke(User $actor, ImportBatch $batch): ImportBatch
    {
        $locked = $this->db->transaction(function () use ($actor, $batch): ImportBatch {
            $locked = ImportBatch::query()->whereKey($batch->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== ImportStatus::Validated) {
                throw new ImportRejected('batch', 'imports.errors.not_editable');
            }
            if ($locked->valid_rows === 0) {
                throw new ImportRejected('batch', 'imports.errors.nothing_to_import');
            }

            ImportBatch::withoutGenericAudit(fn () => $locked->forceFill([
                'status' => ImportStatus::Queued,
                'queued_at' => CarbonImmutable::now('UTC'),
                'created_by_user_id' => $actor->id,
            ])->save());

            $this->audit->record(AuditEvent::ImportQueued, $locked, [], [
                'valid_rows' => $locked->valid_rows,
                'invalid_rows' => $locked->invalid_rows,
                'duplicate_rows' => $locked->duplicate_rows,
            ], metadata: ['document' => $locked->document_id, 'operation' => $locked->operation_id], actor: $actor);

            return $locked;
        });

        CommitTripImport::dispatch($locked->id)->afterCommit();

        return $locked;
    }
}
