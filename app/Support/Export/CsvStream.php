<?php

declare(strict_types=1);

namespace App\Support\Export;

use Closure;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A list as a spreadsheet, streamed rather than built in memory. Values that came from people are
 * neutralised first: a cell starting with "=" is a formula in Excel, not a plate number.
 */
final readonly class CsvStream
{
    /**
     * @param  list<string>  $headers
     * @param  Closure(Closure(list<string>): void): void  $rows  called with a writer for each row
     */
    public function download(string $filename, array $headers, Closure $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headers, $rows): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }

            // Byte-order mark: Excel opens UTF-8 correctly only when it is told.
            fwrite($out, "\u{FEFF}");
            fputcsv($out, $headers, escape: '');

            $rows(function (array $row) use ($out): void {
                fputcsv($out, array_map($this->safe(...), $row), escape: '');
            });

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function safe(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
