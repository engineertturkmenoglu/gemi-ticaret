<?php

declare(strict_types=1);

namespace App\Domain\Import\Actions;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Import\Enums\ImportRowStatus;
use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Enums\TripImportField;
use App\Domain\Import\Exceptions\ImportRejected;
use App\Domain\Import\Services\CellParser;
use App\Domain\Import\Services\ImportFiles;
use App\Domain\Import\Services\SpreadsheetReader;
use App\Domain\Import\Services\TripRowValidator;
use App\Domain\Import\Services\TripUuid;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Models\Counterparty;
use App\Models\Driver;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\TransportLeg;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;

/**
 * Applies a column mapping to every row of the file and stores the outcome for preview. Nothing is
 * imported here; running it again replaces the previous preview.
 */
final readonly class ValidateTripImport
{
    private const int INSERT_CHUNK = 500;

    public function __construct(
        private ConnectionInterface $db,
        private SpreadsheetReader $reader,
        private ImportFiles $files,
        private TripRowValidator $validator,
        private TenantContext $tenant,
    ) {}

    /**
     * @param  array<string, int|string|null>  $mapping  field => column index (empty = not mapped)
     */
    public function __invoke(ImportBatch $batch, array $mapping, UnitOfMeasure $unit, string $dateFormat, string $decimalSeparator, ?string $vesselUlid = null): ImportBatch
    {
        if (! $batch->status->isEditable()) {
            throw new ImportRejected('mapping', 'imports.errors.not_editable');
        }
        $mapping = $this->cleanMapping($batch, $mapping);
        if ($unit->dimension() !== Dimension::Mass) {
            throw new ImportRejected('unit', 'trips.errors.mass_unit');
        }
        if (! array_key_exists($dateFormat, CellParser::DATE_FORMATS) || ! in_array($decimalSeparator, ['.', ','], true)) {
            throw new ImportRejected('date_format', 'imports.errors.options');
        }

        $operation = $batch->operation()->with('dischargePort')->firstOrFail();

        // A spreadsheet of trucks belongs to one ship's discharge; which one is chosen here, not guessed
        // from a column of names that may or may not match the fleet register.
        $parcels = $operation->operationVessels()->orderBy('sequence')->get();
        $parcel = $vesselUlid !== null ? $parcels->firstWhere('ulid', $vesselUlid) : ($parcels->count() === 1 ? $parcels->first() : null);
        if ($vesselUlid !== null && $parcel === null) {
            throw new ImportRejected('vessel', 'trips.errors.vessel_not_on_operation');
        }
        if ($parcel === null && $parcels->count() > 1) {
            throw new ImportRejected('vessel', 'trips.errors.vessel_required');
        }

        $carriers = Counterparty::query()->active()->ofType(CounterpartyType::Carrier)->get(['ulid', 'name'])
            ->mapWithKeys(fn (Counterparty $c) => [mb_strtolower($c->name) => $c->ulid])->all();
        $drivers = Driver::query()->active()->whereNull('anonymized_at')->get(['ulid', 'full_name'])
            ->mapWithKeys(fn (Driver $d) => [mb_strtolower((string) $d->full_name) => $d->ulid])->all();

        $document = $batch->document()->withTrashed()->firstOrFail();
        $companyId = $this->tenant->requireCompany()->id;
        $now = CarbonImmutable::now('UTC')->format('Y-m-d H:i:s');

        return $this->db->transaction(function () use ($batch, $document, $mapping, $unit, $dateFormat, $decimalSeparator, $operation, $carriers, $drivers, $companyId, $now, $parcel): ImportBatch {
            $batch->rows()->delete();

            $counts = $this->files->withLocalCopy($document, function (string $path) use ($document, $mapping, $unit, $dateFormat, $decimalSeparator, $operation, $carriers, $drivers, $companyId, $batch, $now): array {
                $counts = ['total' => 0, 'valid' => 0, 'invalid' => 0, 'duplicate' => 0, 'warning' => 0];
                $seen = [];
                $buffer = [];

                foreach ($this->reader->rows($path, $document->mime_type) as $number => $cells) {
                    if ($number === 1 || array_filter($cells, fn ($c) => $c !== '') === []) {
                        continue; // header or blank line
                    }

                    $result = $this->validator->validate($operation, $cells, $mapping, $unit, $dateFormat, $decimalSeparator, $carriers, $drivers);
                    $status = $result['status'];
                    $errors = $result['errors'];
                    if ($status === ImportRowStatus::Valid && isset($seen[$result['fingerprint']])) {
                        $status = ImportRowStatus::Duplicate;
                        $errors = [(string) __('imports.row_errors.duplicate_in_file', ['row' => $seen[$result['fingerprint']]])];
                    }
                    if ($status === ImportRowStatus::Valid) {
                        $seen[$result['fingerprint']] = $number;
                    }

                    $counts['total']++;
                    $counts[match ($status) {
                        ImportRowStatus::Valid => 'valid',
                        ImportRowStatus::Duplicate => 'duplicate',
                        default => 'invalid',
                    }]++;
                    if ($result['warnings'] !== [] && $status === ImportRowStatus::Valid) {
                        $counts['warning']++;
                    }

                    $buffer[] = [
                        'company_id' => $companyId,
                        'import_batch_id' => $batch->id,
                        'row_number' => $number,
                        'fingerprint' => $result['fingerprint'],
                        'status' => $status->value,
                        'data' => (string) json_encode($result['data']),
                        'errors' => $errors === [] ? null : (string) json_encode($errors),
                        'warnings' => $result['warnings'] === [] ? null : (string) json_encode($result['warnings']),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                    if (count($buffer) >= self::INSERT_CHUNK) {
                        $counts = $this->flush($buffer, $counts);
                        $buffer = [];
                    }
                }

                return $this->flush($buffer, $counts);
            });

            if ($counts['total'] === 0) {
                throw new ImportRejected('file', 'imports.errors.empty');
            }

            $batch->forceFill([
                'status' => ImportStatus::Validated,
                'mapping' => $mapping,
                'options' => ['unit' => $unit->value, 'date_format' => $dateFormat, 'decimal_separator' => $decimalSeparator, 'vessel' => $parcel?->ulid],
                'total_rows' => $counts['total'],
                'valid_rows' => $counts['valid'],
                'invalid_rows' => $counts['invalid'],
                'duplicate_rows' => $counts['duplicate'],
                'warning_rows' => $counts['warning'],
                'validated_at' => $now,
            ])->save();

            return $batch;
        });
    }

    /**
     * @param  array<string, int|string|null>  $mapping
     * @return array<string, int>
     */
    private function cleanMapping(ImportBatch $batch, array $mapping): array
    {
        $clean = [];
        foreach (TripImportField::cases() as $field) {
            $value = $mapping[$field->value] ?? null;
            if ($value === null || $value === '') {
                if ($field->isRequired()) {
                    throw new ImportRejected('mapping.'.$field->value, 'imports.errors.required_column', ['field' => $field->label()]);
                }

                continue;
            }
            if (! is_numeric($value) || (int) $value < 0 || (int) $value >= count($batch->headers)) {
                throw new ImportRejected('mapping.'.$field->value, 'imports.errors.unknown_column');
            }
            $clean[$field->value] = (int) $value;
        }

        if (count($clean) !== count(array_unique($clean))) {
            throw new ImportRejected('mapping', 'imports.errors.column_twice');
        }

        return $clean;
    }

    /**
     * Inserts buffered rows; valid rows whose trip already exists in the operation (same
     * fingerprint → same client UUID) become duplicates.
     *
     * @param  list<array<string, string|int|null>>  $buffer
     * @param  array{total: int, valid: int, invalid: int, duplicate: int, warning: int}  $counts
     * @return array{total: int, valid: int, invalid: int, duplicate: int, warning: int}
     */
    private function flush(array $buffer, array $counts): array
    {
        if ($buffer === []) {
            return $counts;
        }

        $uuids = [];
        foreach ($buffer as $row) {
            if ($row['status'] === ImportRowStatus::Valid->value) {
                $uuids[] = TripUuid::forLoad((string) $row['fingerprint']);
            }
        }
        $existing = $uuids === [] ? [] : TransportLeg::query()->whereIn('client_uuid', $uuids)->pluck('client_uuid')->flip()->all();

        foreach ($buffer as $i => $row) {
            if ($row['status'] === ImportRowStatus::Valid->value && isset($existing[TripUuid::forLoad((string) $row['fingerprint'])])) {
                $buffer[$i]['status'] = ImportRowStatus::Duplicate->value;
                $buffer[$i]['errors'] = (string) json_encode([__('imports.row_errors.already_imported')]);
                $counts['valid']--;
                $counts['duplicate']++;
                if ($row['warnings'] !== null) {
                    $counts['warning']--;
                }
            }
        }

        ImportRow::query()->insert($buffer);

        return $counts;
    }
}
