<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Anomaly\Services\AnomalyDetectionTrigger;
use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Import\Enums\ImportRowStatus;
use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Services\TripUuid;
use App\Domain\Logistics\Actions\RecordTruckArrival;
use App\Domain\Logistics\Actions\RecordTruckLoad;
use App\Domain\Logistics\DTOs\TruckArrivalData;
use App\Domain\Logistics\DTOs\TruckLoadData;
use App\Domain\Logistics\Exceptions\InvalidTrip;
use App\Domain\Logistics\ValueObjects\WeighbridgeReading;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Models\Counterparty;
use App\Models\Driver;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Operation;
use App\Models\OperationVessel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Imports the valid rows of a batch through the same actions as live capture. Runs in the tenant
 * of the dispatcher (hidden context). Every row is idempotent (deterministic client UUIDs), so a
 * retried or re-dispatched job continues where it stopped without duplicating trips.
 */
final class CommitTripImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 900;

    public function __construct(public readonly int $batchId) {}

    public function handle(RecordTruckLoad $load, RecordTruckArrival $arrive, AuditLogger $audit): void
    {
        $batch = ImportBatch::query()->with(['operation.dischargePort', 'createdBy'])->find($this->batchId);
        if ($batch === null || ! $batch->status->isRunning()) {
            return;
        }

        $actor = $batch->createdBy;
        if (! $actor instanceof User) {
            $this->fail(new \RuntimeException('Import batch has no acting user.'));

            return;
        }

        ImportBatch::withoutGenericAudit(fn () => $batch->forceFill(['status' => ImportStatus::Processing])->save());

        $operation = $batch->operation;
        $unit = UnitOfMeasure::from((string) ($batch->options['unit'] ?? 'kg'));
        // Every trip in the file came off the ship chosen when the mapping was validated.
        $parcel = isset($batch->options['vessel'])
            ? $operation->operationVessels()->where('ulid', (string) $batch->options['vessel'])->first()
            : null;

        // One anomaly detection for the whole batch, not one per imported trip.
        AnomalyDetectionTrigger::paused(fn () => $batch->rows()->where('status', ImportRowStatus::Valid)->orderBy('id')->chunkById(200, function ($rows) use ($load, $arrive, $actor, $operation, $unit, $parcel): void {
            /** @var ImportRow $row */
            foreach ($rows as $row) {
                $this->importRow($row, $load, $arrive, $actor, $operation, $unit, $parcel);
            }
        }));
        AnomalyDetectionTrigger::operationChanged($operation->id);

        $counts = $batch->rows()->toBase()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');
        ImportBatch::withoutGenericAudit(fn () => $batch->forceFill([
            'status' => ImportStatus::Completed,
            'imported_rows' => (int) ($counts[ImportRowStatus::Imported->value] ?? 0),
            'failed_rows' => (int) ($counts[ImportRowStatus::Failed->value] ?? 0),
            'duplicate_rows' => (int) ($counts[ImportRowStatus::Duplicate->value] ?? 0),
            'completed_at' => CarbonImmutable::now('UTC'),
        ])->save());

        $audit->record(AuditEvent::ImportCompleted, $batch, [], [
            'imported_rows' => $batch->imported_rows,
            'failed_rows' => $batch->failed_rows,
            'duplicate_rows' => $batch->duplicate_rows,
        ], actor: $actor);
    }

    private function importRow(ImportRow $row, RecordTruckLoad $load, RecordTruckArrival $arrive, User $actor, Operation $operation, UnitOfMeasure $unit, ?OperationVessel $parcel): void
    {
        $d = $row->data;
        $value = fn (string $key): ?string => isset($d[$key]) && $d[$key] !== '' ? (string) $d[$key] : null;

        try {
            $leg = $load($actor, $operation, new TruckLoadData(
                vehicle: (string) $value('vehicle'),
                reading: WeighbridgeReading::from($value('port_gross'), $value('port_tare'), $value('port_net'), $unit),
                measuredAt: CarbonImmutable::parse((string) $value('port_measured_at'), 'UTC'),
                confidence: DataConfidence::Imported,
                trailer: $value('trailer'),
                carrier: $value('carrier') !== null ? Counterparty::query()->where('ulid', $value('carrier'))->first() : null,
                operationVessel: $parcel,
                driver: $value('driver') !== null ? Driver::query()->where('ulid', $value('driver'))->first() : null,
                ticketNumber: $value('port_ticket'),
                waybillNumber: $value('waybill_number'),
                sealNumbers: $value('seals') !== null ? (preg_split('/[\s,;]+/', (string) $value('seals')) ?: []) : [],
                clientUuid: TripUuid::forLoad($row->fingerprint),
            ));

            if ($value('dest_measured_at') !== null) {
                $leg = $arrive($actor, $leg, new TruckArrivalData(
                    reading: WeighbridgeReading::from($value('dest_gross'), $value('dest_tare'), $value('dest_net'), $unit),
                    measuredAt: CarbonImmutable::parse((string) $value('dest_measured_at'), 'UTC'),
                    confidence: DataConfidence::Imported,
                    ticketNumber: $value('dest_ticket'),
                    clientUuid: TripUuid::forArrival($row->fingerprint),
                ));
            }

            // A trip another batch already brought in is a duplicate here, not a new import.
            $importedElsewhere = ! $leg->wasRecentlyCreated && ImportRow::query()
                ->where('transport_leg_id', $leg->id)->where('import_batch_id', '!=', $row->import_batch_id)->exists();

            $row->forceFill($importedElsewhere
                ? ['status' => ImportRowStatus::Duplicate, 'errors' => [__('imports.row_errors.already_imported')]]
                : ['status' => ImportRowStatus::Imported, 'transport_leg_id' => $leg->id, 'errors' => null])->save();
        } catch (InvalidTrip $e) {
            $row->forceFill(['status' => ImportRowStatus::Failed, 'errors' => [__($e->translationKey)]])->save();
        }
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Trip import failed', ['batch' => $this->batchId, 'exception' => $exception?->getMessage()]);

        ImportBatch::query()->whereKey($this->batchId)->first()?->forceFill([
            'status' => ImportStatus::Failed,
            'failure' => mb_substr((string) $exception?->getMessage(), 0, 500),
        ])->save();
    }
}
