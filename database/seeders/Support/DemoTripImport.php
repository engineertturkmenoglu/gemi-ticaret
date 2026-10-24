<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

use App\Domain\Import\Actions\QueueTripImport;
use App\Domain\Import\Actions\StartTripImport;
use App\Domain\Import\Actions\ValidateTripImport;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Models\ImportBatch;
use App\Models\Operation;
use App\Models\OperationVessel;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;

/**
 * A carrier's spreadsheet of trips, the way a dispatch desk sends it (Turkish headers, semicolons, decimal commas,
 * tonnes, port local time), taken through the same upload → mapping → validation → commit path a person uses.
 */
final class DemoTripImport
{
    public const string HEADER = 'Plaka;Nakliyeci;Şoför;İrsaliye No;Yükleme Tarihi;Liman Brüt;Liman Dara;Liman Net;Liman Fiş No;Varış Tarihi;Varış Net;Varış Fiş No';

    /**
     * One spreadsheet row. Weights in kilograms, written out as tonnes with a decimal comma; times written in the
     * discharge port's local time.
     *
     * @return list<string>
     */
    public static function row(string $plate, string $carrier, string $driver, string $waybill, CarbonImmutable $loadedAt, int $grossKg, int $tareKg, string $ticket, ?CarbonImmutable $arrivedAt, ?int $destinationNetKg, ?string $destinationTicket, string $zone = 'Europe/Istanbul'): array
    {
        $tonnes = fn (int $kg): string => number_format($kg / 1000, 3, ',', '');

        return [
            $plate, $carrier, $driver, $waybill, $loadedAt->setTimezone($zone)->format('d.m.Y H:i'),
            $tonnes($grossKg), $tonnes($tareKg), '', $ticket,
            $arrivedAt?->setTimezone($zone)->format('d.m.Y H:i') ?? '', $destinationNetKg !== null ? $tonnes($destinationNetKg) : '', $destinationTicket ?? '',
        ];
    }

    /**
     * Uploads the rows as a CSV, confirms the mapping the system guessed and validates every row; with $commit the
     * valid rows are imported right away (synchronously, so the seeded data is complete when the seeder returns),
     * otherwise the batch waits on its preview screen for a person.
     *
     * @param  list<list<string>>  $rows
     */
    public static function run(User $actor, Operation $operation, string $filename, array $rows, bool $commit = true, ?OperationVessel $parcel = null): ImportBatch
    {
        $csv = self::HEADER."\n".implode("\n", array_map(fn (array $cells): string => implode(';', $cells), $rows))."\n";
        $path = (string) tempnam(sys_get_temp_dir(), 'demo-import');
        file_put_contents($path, $csv);

        try {
            $batch = app(StartTripImport::class)($actor, $operation, new UploadedFile($path, $filename, 'text/csv', null, true));
        } finally {
            @unlink($path);
        }

        $batch = app(ValidateTripImport::class)($batch, $batch->mapping ?? [], UnitOfMeasure::MetricTonne, 'd.m.Y H:i', ',', $parcel?->ulid);
        if (! $commit) {
            return $batch;
        }

        // The commit job is queued after the transaction; run it here and now instead of on the worker.
        $queue = config('queue.default');
        config(['queue.default' => 'sync']);
        try {
            app(QueueTripImport::class)($actor, $batch);
        } finally {
            config(['queue.default' => $queue]);
        }

        return $batch->refresh();
    }
}
