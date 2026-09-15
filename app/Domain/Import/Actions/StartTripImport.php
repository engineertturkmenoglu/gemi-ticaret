<?php

declare(strict_types=1);

namespace App\Domain\Import\Actions;

use App\Domain\Document\Actions\StoreDocument;
use App\Domain\Document\Enums\DocumentType;
use App\Domain\Document\Exceptions\DocumentRejected;
use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Import\Enums\TripImportField;
use App\Domain\Import\Exceptions\ImportRejected;
use App\Domain\Import\Services\CellParser;
use App\Domain\Import\Services\ImportFiles;
use App\Domain\Import\Services\SpreadsheetReader;
use App\Models\Document;
use App\Models\ImportBatch;
use App\Models\Operation;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;

/**
 * Stores an uploaded trip spreadsheet as a document of the operation, reads its header and a few
 * sample rows, and proposes a column mapping and parsing options.
 */
final readonly class StartTripImport
{
    private const int SAMPLE_ROWS = 5;

    public function __construct(
        private StoreDocument $documents,
        private SpreadsheetReader $reader,
        private ImportFiles $files,
        private CellParser $cells,
        private TenantContext $tenant,
    ) {}

    public function __invoke(User $actor, Operation $operation, UploadedFile $file): ImportBatch
    {
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) $file->getRealPath());
        if (! in_array($mime, SpreadsheetReader::MIME_TYPES, true)) {
            throw new ImportRejected('file', 'imports.errors.file_type');
        }

        $sha256 = (string) hash_file('sha256', (string) $file->getRealPath());

        try {
            /** @var Document $document */
            $document = $operation->documents()->where('sha256', $sha256)->first()
                ?? ($this->documents)($actor, $operation, $file, DocumentType::ImportFile);
        } catch (DocumentRejected $e) {
            throw new ImportRejected('file', $e->translationKey);
        }

        [$headers, $sample] = $this->files->withLocalCopy($document, function (string $path) use ($document): array {
            $headers = null;
            $sample = [];
            foreach ($this->reader->rows($path, $document->mime_type) as $cells) {
                if ($headers === null) {
                    $headers = array_map(fn (string|DateTimeInterface $c, int $i) => $c instanceof DateTimeInterface || $c === '' ? __('imports.column', ['number' => $i + 1]) : mb_substr($c, 0, 100), $cells, array_keys($cells));

                    continue;
                }
                $sample[] = array_map(fn (string|DateTimeInterface $c) => $c instanceof DateTimeInterface ? $c->format('Y-m-d H:i:s') : mb_substr($c, 0, 100), $cells);
                if (count($sample) >= self::SAMPLE_ROWS) {
                    break;
                }
            }

            return [$headers ?? [], $sample];
        });

        if ($headers === [] || $sample === []) {
            throw new ImportRejected('file', 'imports.errors.empty');
        }

        $mapping = TripImportField::guessMapping($headers);

        $batch = new ImportBatch;
        $batch->forceFill([
            'operation_id' => $operation->id,
            'document_id' => $document->id,
            'created_by_user_id' => $actor->id,
            'kind' => ImportBatch::KIND_TRUCK_TRIPS,
            'status' => ImportStatus::Uploaded,
            'headers' => $headers,
            'sample' => $sample,
            'mapping' => $mapping,
            'options' => [
                'unit' => $this->tenant->requireCompany()->mass_unit->value,
                'date_format' => $this->guessDateFormat($sample, $mapping[TripImportField::PortMeasuredAt->value] ?? null, $operation),
                'decimal_separator' => $this->guessDecimalSeparator($sample, $mapping),
            ],
        ])->save();

        return $batch;
    }

    /**
     * @param  list<list<string>>  $sample
     */
    private function guessDateFormat(array $sample, ?int $column, Operation $operation): string
    {
        $values = $column === null ? [] : array_values(array_filter(array_map(fn (array $row) => $row[$column] ?? '', $sample)));
        $zone = $operation->dischargePort->zone();
        $best = null;
        $bestCount = 0;
        foreach (array_keys(CellParser::DATE_FORMATS) as $format) {
            $parsed = count(array_filter($values, fn (string $v) => $this->cells->dateTime($v, $format, $zone) instanceof CarbonImmutable));
            if ($parsed > $bestCount) {
                [$best, $bestCount] = [$format, $parsed];
            }
        }
        if ($best !== null) {
            return $best;
        }

        return app()->getLocale() === 'tr' ? 'd.m.Y H:i' : 'Y-m-d H:i';
    }

    /**
     * @param  list<list<string>>  $sample
     * @param  array<string, int>  $mapping
     */
    private function guessDecimalSeparator(array $sample, array $mapping): string
    {
        $columns = array_filter(array_map(fn (TripImportField $f) => $mapping[$f->value] ?? null, [TripImportField::PortGross, TripImportField::PortTare, TripImportField::PortNet]), fn ($c) => $c !== null);
        foreach ($sample as $row) {
            foreach ($columns as $column) {
                if (preg_match('/^\d{1,3}(\.\d{3})*,\d+$/', $row[$column] ?? '') === 1) {
                    return ',';
                }
            }
        }

        return '.';
    }
}
