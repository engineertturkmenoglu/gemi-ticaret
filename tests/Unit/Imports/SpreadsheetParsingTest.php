<?php

declare(strict_types=1);

namespace Tests\Unit\Imports;

use App\Domain\Import\Enums\TripImportField;
use App\Domain\Import\Exceptions\ImportRejected;
use App\Domain\Import\Services\CellParser;
use App\Domain\Import\Services\SpreadsheetReader;
use DateTimeZone;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SpreadsheetParsingTest extends TestCase
{
    #[Test]
    public function decimals_respect_the_chosen_separator_and_well_formed_thousands_groups(): void
    {
        $cells = new CellParser;

        $this->assertSame('46.32', $cells->decimal('46,32', ','));
        $this->assertSame('32140.5', $cells->decimal('32.140,5', ','));
        $this->assertSame('32140.5', $cells->decimal('32,140.5', '.'));
        $this->assertSame('46.320', $cells->decimal(' 46.320 ', '.'));
        $this->assertNull($cells->decimal('', '.'));
        $this->assertFalse($cells->decimal('46,32', '.'));
        $this->assertFalse($cells->decimal('1.2.3', ','));
        $this->assertFalse($cells->decimal('abc', '.'));
    }

    #[Test]
    public function wall_clock_times_are_read_in_the_port_zone_and_strictly_by_format(): void
    {
        $cells = new CellParser;
        $zone = new DateTimeZone('Europe/Istanbul');

        $this->assertSame('2026-09-15 05:05:00', ($cells->dateTime('15.09.2026 08:05', 'd.m.Y H:i', $zone) ?: null)?->format('Y-m-d H:i:s'));
        $this->assertSame('2026-09-15 05:05:30', ($cells->dateTime('15.09.2026 08:05:30', 'd.m.Y H:i', $zone) ?: null)?->format('Y-m-d H:i:s'));
        $this->assertFalse($cells->dateTime('31.02.2026 08:05', 'd.m.Y H:i', $zone));
        $this->assertFalse($cells->dateTime('09/15/2026 08:05', 'd/m/Y H:i', $zone));
        $this->assertNull($cells->dateTime('', 'd.m.Y H:i', $zone));
        $this->assertSame('2026-09-15 06:00:00', ($cells->dateTime(new \DateTimeImmutable('2026-09-15 09:00:00', new DateTimeZone('UTC')), 'Y-m-d H:i', $zone) ?: null)?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function turkish_excel_csv_in_windows_1254_with_semicolons_is_read(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents((string) $path, (string) mb_convert_encoding("Plaka;Şoför;Yükleme Tarihi\n31 AL 101;Ahmet Çağlar;15.09.2026 08:05\n", 'Windows-1254', 'UTF-8'));

        $rows = iterator_to_array((new SpreadsheetReader)->rows((string) $path, 'text/csv'));

        $this->assertSame(['Plaka', 'Şoför', 'Yükleme Tarihi'], $rows[1]);
        $this->assertSame(['31 AL 101', 'Ahmet Çağlar', '15.09.2026 08:05'], $rows[2]);
        $this->assertEquals(['vehicle' => 0, 'driver' => 1, 'port_measured_at' => 2], TripImportField::guessMapping($rows[1]));
    }

    #[Test]
    public function oversized_files_are_refused(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'csv');
        file_put_contents((string) $path, "plate,time\n".str_repeat("34 AB 1,2026-09-15 08:00\n", SpreadsheetReader::MAX_ROWS + 1));

        $this->expectException(ImportRejected::class);
        iterator_to_array((new SpreadsheetReader)->rows((string) $path, 'text/csv'));
    }
}
