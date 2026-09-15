<?php

declare(strict_types=1);

namespace App\Domain\Import\Services;

use App\Domain\Import\Exceptions\ImportRejected;
use DateTimeInterface;
use Generator;
use OpenSpout\Reader\CSV\Options as CsvOptions;
use OpenSpout\Reader\CSV\Reader as CsvReader;
use OpenSpout\Reader\XLSX\Reader as XlsxReader;
use Throwable;

/**
 * Streams the first sheet of an XLSX file or a CSV file as rows of scalar cells. CSV delimiter
 * (comma, semicolon, tab) is detected; non-UTF-8 CSVs are read as Windows-1254 (Turkish Excel).
 * XLSX date cells come back as DateTimeInterface holding the wall-clock value.
 */
final class SpreadsheetReader
{
    public const int MAX_ROWS = 5000;

    public const string XLSX = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    public const array MIME_TYPES = ['text/csv', 'text/plain', self::XLSX];

    /**
     * @return Generator<int, list<string|DateTimeInterface>> row number (1-based, header = 1) => cells
     */
    public function rows(string $path, string $mime): Generator
    {
        if (! in_array($mime, self::MIME_TYPES, true)) {
            throw new ImportRejected('file', 'imports.errors.file_type');
        }

        $reader = $mime === self::XLSX ? new XlsxReader : $this->csvReader($path);

        try {
            $reader->open($path);
        } catch (Throwable) {
            throw new ImportRejected('file', 'imports.errors.unreadable');
        }

        try {
            $number = 0;
            foreach ($reader->getSheetIterator() as $sheet) {
                foreach ($sheet->getRowIterator() as $row) {
                    $number++;
                    if ($number > self::MAX_ROWS + 1) {
                        throw new ImportRejected('file', 'imports.errors.too_many_rows', ['max' => self::MAX_ROWS]);
                    }

                    yield $number => array_map($this->cell(...), array_values($row->toArray()));
                }
                break; // first sheet only
            }
        } finally {
            $reader->close();
        }
    }

    private function cell(mixed $value): string|DateTimeInterface
    {
        return match (true) {
            $value instanceof DateTimeInterface => $value,
            is_string($value) => trim((string) preg_replace('/^\x{FEFF}/u', '', $value)),
            // Numeric cells: PHP's shortest round-trip representation ("46.32", not 46.319999…).
            is_int($value), is_float($value) => $this->number($value),
            is_bool($value) => $value ? '1' : '0',
            default => '',
        };
    }

    private function number(int|float $value): string
    {
        if (is_int($value)) {
            return (string) $value;
        }
        $text = (string) $value;

        return str_contains($text, 'E') ? rtrim(rtrim(sprintf('%.6F', $value), '0'), '.') : $text;
    }

    private function csvReader(string $path): CsvReader
    {
        $head = (string) file_get_contents($path, length: 64 * 1024);
        $firstLine = strtok($head, "\r\n") ?: '';
        $delimiter = collect([',', ';', "\t"])->sortByDesc(fn (string $d) => substr_count($firstLine, $d))->first() ?? ',';
        $encoding = mb_check_encoding($head, 'UTF-8') ? 'UTF-8' : 'Windows-1254';

        return new CsvReader(new CsvOptions(FIELD_DELIMITER: $delimiter, ENCODING: $encoding));
    }
}
