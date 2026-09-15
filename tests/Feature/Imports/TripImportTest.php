<?php

declare(strict_types=1);

namespace Tests\Feature\Imports;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Import\Enums\ImportRowStatus;
use App\Domain\Import\Enums\ImportStatus;
use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Jobs\CommitTripImport;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Document;
use App\Models\ImportBatch;
use App\Models\ImportRow;
use App\Models\Operation;
use App\Models\Port;
use App\Models\TransportLeg;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class TripImportTest extends TestCase
{
    use RefreshDatabase;

    private const string TURKISH_CSV = <<<'CSV'
        Plaka;Nakliyeci;Şoför;İrsaliye No;Yükleme Tarihi;Liman Brüt;Liman Dara;Liman Net;Liman Fiş No;Varış Tarihi;Varış Net;Varış Fiş No
        31 AL 101;Anadolu Lojistik;;IRS-1;15.09.2026 08:05;46,320;14,180;;P-1;15.09.2026 09:40;32,050;D-1
        31 AL 102;Bilinmeyen Nakliyat;;IRS-2;15.09.2026 08:15;45,000;14,000;;P-2;;;
        ;Anadolu Lojistik;;IRS-3;15.09.2026 08:20;45,000;14,000;;P-3;;;
        31 AL 104;;;IRS-4;2026-09-15 08:25;45,000;14,000;;P-4;;;
        31 AL 105;;;IRS-5;15.09.2026 08:30;45,000;14,000;31,500;P-5;;;
        31 AL 106;;;IRS-6;15.09.2026 18:30;45,000;14,000;;P-6;;;
        31 AL 101;Anadolu Lojistik;;IRS-1;15.09.2026 08:05;46,320;14,180;;P-1;15.09.2026 09:40;32,050;D-1
        =cmd|' /C calc'!A0;;;IRS-8;15.09.2026 08:40;abc;14,000;;P-8;;;
        CSV;

    private Company $atlas;

    private User $coordinator;

    private Operation $operation;

    private Counterparty $carrier;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->coordinator = $this->memberWithRole($this->atlas, SystemRole::LogisticsCoordinator);
        $this->operation = $this->operationFor($this->atlas);
        $this->carrier = $this->tenant()->runForCompany($this->atlas, function (): Counterparty {
            $carrier = Counterparty::factory()->create(['name' => 'Anadolu Lojistik']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $carrier->id, 'type' => CounterpartyType::Carrier])->save();

            return $carrier;
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function operationFor(Company $company, OperationStatus $status = OperationStatus::Discharging): Operation
    {
        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        return $this->tenant()->runForCompany($company, function () use ($coal, $taranto, $iskenderun, $status): Operation {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-'.uniqid(), 'status' => $status, 'status_changed_at' => now()])->save();

            return $operation;
        });
    }

    private function csv(string $content = self::TURKISH_CSV, string $name = 'seferler.csv'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function upload(UploadedFile $file, ?User $actor = null, ?Operation $operation = null): TestResponse
    {
        $operation ??= $this->operation;

        return $this->actingAs($actor ?? $this->coordinator)->from("/operations/{$operation->ulid}/trips/imports")
            ->post("/operations/{$operation->ulid}/trips/imports", ['file' => $file]);
    }

    private function latestBatch(): ImportBatch
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => ImportBatch::query()->latest('id')->firstOrFail());
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function validateBatch(ImportBatch $batch, array $overrides = []): TestResponse
    {
        return $this->actingAs($this->coordinator)->from("/trip-imports/{$batch->ulid}")->post("/trip-imports/{$batch->ulid}/validate", array_merge([
            'mapping' => $batch->mapping,
            'unit' => 't',
            'date_format' => $batch->options['date_format'] ?? 'd.m.Y H:i',
            'decimal_separator' => $batch->options['decimal_separator'] ?? '.',
        ], $overrides));
    }

    /**
     * @return array<int, ImportRow>
     */
    private function rows(ImportBatch $batch): array
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => ImportRow::query()->where('import_batch_id', $batch->id)->orderBy('row_number')->get()->keyBy('row_number')->all());
    }

    #[Test]
    public function a_turkish_csv_is_mapped_validated_previewed_and_imported(): void
    {
        $this->upload($this->csv())->assertSessionHasNoErrors()->assertRedirect();
        $batch = $this->latestBatch();

        $this->assertSame(ImportStatus::Uploaded, $batch->status);
        $this->assertEquals(['vehicle' => 0, 'carrier' => 1, 'driver' => 2, 'waybill_number' => 3, 'port_measured_at' => 4, 'port_gross' => 5, 'port_tare' => 6, 'port_net' => 7, 'port_ticket' => 8, 'dest_measured_at' => 9, 'dest_net' => 10, 'dest_ticket' => 11], $batch->mapping);
        $this->assertSame('d.m.Y H:i', $batch->options['date_format'] ?? null);
        $this->assertSame(',', $batch->options['decimal_separator'] ?? null);
        $this->actingAs($this->coordinator)->get("/trip-imports/{$batch->ulid}")->assertOk()->assertSee('Liman Brüt')->assertSee(__('imports.mapping.submit'));

        $this->validateBatch($batch)->assertSessionHasNoErrors()->assertRedirect("/trip-imports/{$batch->ulid}");
        $batch = $batch->fresh();
        $this->assertSame(ImportStatus::Validated, $batch?->status);
        $this->assertSame([8, 2, 5, 1, 1], [$batch->total_rows, $batch->valid_rows, $batch->invalid_rows, $batch->duplicate_rows, $batch->warning_rows]);

        $rows = $this->rows($batch);
        $this->assertSame(ImportRowStatus::Valid, $rows[2]->status);
        $this->assertSame($this->carrier->ulid, $rows[2]->data['carrier']);
        $this->assertSame('2026-09-15 05:05:00', $rows[2]->data['port_measured_at']); // Iskenderun UTC+3
        $this->assertSame('32140.000', $rows[2]->data['port_net_base']);
        $this->assertSame([__('imports.row_warnings.unknown_carrier', ['name' => 'Bilinmeyen Nakliyat'])], $rows[3]->warnings);
        $this->assertSame([__('imports.row_errors.required', ['field' => __('imports.fields.vehicle')])], $rows[4]->errors);
        $this->assertStringContainsString('2026-09-15 08:25', (string) ($rows[5]->errors[0] ?? ''));
        $this->assertStringContainsString(__('trips.errors.net_mismatch'), (string) ($rows[6]->errors[0] ?? ''));
        $this->assertStringContainsString(__('trips.errors.future'), (string) ($rows[7]->errors[0] ?? ''));
        $this->assertSame(ImportRowStatus::Duplicate, $rows[8]->status);
        $this->assertSame([__('imports.row_errors.duplicate_in_file', ['row' => 2])], $rows[8]->errors);
        $this->assertSame(ImportRowStatus::Invalid, $rows[9]->status);

        // Error report: problem rows only, formula cells neutralised.
        $report = $this->actingAs($this->coordinator)->get("/trip-imports/{$batch->ulid}/errors.csv")->assertOk()->streamedContent();
        $this->assertStringNotContainsString("\n2,", $report);
        $this->assertStringContainsString('4,', $report);
        $this->assertStringContainsString("'=cmd", $report);
        $this->assertStringNotContainsString(',=cmd', $report);

        $this->assertSame(0, $this->tenant()->runForCompany($this->atlas, fn () => TransportLeg::query()->count()), 'Validation imports nothing.');

        $this->actingAs($this->coordinator)->post("/trip-imports/{$batch->ulid}/commit")->assertRedirect();
        $batch = $batch->fresh();
        $this->assertSame(ImportStatus::Completed, $batch?->status);
        $this->assertSame([2, 0], [$batch->imported_rows, $batch->failed_rows]);
        $this->assertCount(1, $this->auditEntries(AuditEvent::ImportQueued));
        $this->assertCount(1, $this->auditEntries(AuditEvent::ImportCompleted));

        $legs = $this->tenant()->runForCompany($this->atlas, fn () => TransportLeg::query()->with('measurements')->orderBy('sequence')->get());
        $this->assertCount(2, $legs);
        $this->assertSame(LegStatus::Delivered, $legs[0]->status);
        $this->assertSame($this->carrier->id, $legs[0]->carrier_id);
        $this->assertSame('IRS-1', $legs[0]->waybill_number);
        $this->assertSame(DataConfidence::Imported, $legs[0]->measurementAt(MeasurementPoint::WeighbridgePort)?->confidence);
        $this->assertSame('32140.000', $legs[0]->measurementAt(MeasurementPoint::WeighbridgePort)?->quantity_base);
        $this->assertSame('D-1', $legs[0]->measurementAt(MeasurementPoint::WeighbridgeDestination)?->ticket_number);
        $this->assertSame(LegStatus::InTransit, $legs[1]->status);
        $this->assertNull($legs[1]->carrier_id);

        $this->actingAs($this->coordinator)->get("/trip-imports/{$batch->ulid}")->assertOk()->assertSee('data-import-status="completed"', false);
    }

    #[Test]
    public function importing_the_same_file_again_or_rerunning_the_job_creates_no_duplicates(): void
    {
        $this->upload($this->csv())->assertSessionHasNoErrors();
        $first = $this->latestBatch();
        $this->validateBatch($first)->assertSessionHasNoErrors();
        $this->actingAs($this->coordinator)->post("/trip-imports/{$first->ulid}/commit");

        // A retried job over the same rows is a no-op.
        $this->tenant()->runForCompany($this->atlas, function () use ($first): void {
            ImportRow::query()->where('import_batch_id', $first->id)->where('status', ImportRowStatus::Imported)->update(['status' => ImportRowStatus::Valid->value]);
            $first->fresh()?->forceFill(['status' => ImportStatus::Queued])->save();
            dispatch_sync(new CommitTripImport($first->id));
        });
        $this->assertSame(2, $this->tenant()->runForCompany($this->atlas, fn () => TransportLeg::query()->count() + 0));
        $this->assertSame(2, $first->fresh()?->imported_rows);

        // Same file uploaded again: stored once, every trip recognised as already imported.
        $this->upload($this->csv(name: 'seferler-kopya.csv'))->assertSessionHasNoErrors();
        $second = $this->latestBatch();
        $this->assertNotSame($first->id, $second->id);
        $this->assertSame($first->document_id, $second->document_id);
        $this->validateBatch($second)->assertSessionHasNoErrors();
        $second = $second->fresh();
        $this->assertSame([0, 2], [$second?->valid_rows, $this->rows($second)[2]->status === ImportRowStatus::Duplicate ? 2 : 0]);
        $this->assertSame([__('imports.row_errors.already_imported')], $this->rows($second)[3]->errors);

        $this->actingAs($this->coordinator)->post("/trip-imports/{$second->ulid}/commit")->assertSessionHasErrors(['batch' => __('imports.errors.nothing_to_import')]);
        $this->assertSame(2, $this->tenant()->runForCompany($this->atlas, fn () => TransportLeg::query()->count()));

        // A committed batch can neither be re-validated nor committed twice.
        $this->validateBatch($first)->assertSessionHasErrors(['mapping' => __('imports.errors.not_editable')]);
        $this->actingAs($this->coordinator)->post("/trip-imports/{$first->ulid}/commit")->assertSessionHasErrors(['batch' => __('imports.errors.not_editable')]);
    }

    #[Test]
    public function two_previews_of_the_same_file_import_the_trips_only_once(): void
    {
        $this->upload($this->csv())->assertSessionHasNoErrors();
        $first = $this->latestBatch();
        $this->upload($this->csv(name: 'again.csv'))->assertSessionHasNoErrors();
        $second = $this->latestBatch();
        $this->validateBatch($first)->assertSessionHasNoErrors();
        $this->validateBatch($second)->assertSessionHasNoErrors();
        $this->assertSame(2, $second->fresh()?->valid_rows);

        $this->actingAs($this->coordinator)->post("/trip-imports/{$first->ulid}/commit");
        $this->actingAs($this->coordinator)->post("/trip-imports/{$second->ulid}/commit");

        $this->assertSame([2, 1], [$first->fresh()?->imported_rows, $first->fresh()?->duplicate_rows]);
        $this->assertSame([0, 3], [$second->fresh()?->imported_rows, $second->fresh()?->duplicate_rows]);
        $this->assertSame(2, $this->tenant()->runForCompany($this->atlas, fn () => TransportLeg::query()->count()));
    }

    #[Test]
    public function xlsx_files_with_date_and_number_cells_are_imported(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
        $writer = new Writer;
        $writer->openToFile($path);
        $writer->addRow(Row::fromValues(['Truck plate', 'Loaded at', 'Gross', 'Tare', 'Ticket', 'Arrived at', 'Arrival net']));
        $date = (new Style)->withFormat('yyyy-mm-dd hh:mm');
        $writer->addRow(new Row([
            Cell::fromValue('34 XL 1'), Cell::fromValue(new DateTimeImmutable('2026-09-15 09:00:00'), $date), Cell::fromValue(40.5), Cell::fromValue(15.25),
            Cell::fromValue(1001), Cell::fromValue(new DateTimeImmutable('2026-09-15 10:30:00'), $date), Cell::fromValue(25.2),
        ]));
        $writer->addRow(Row::fromValues(['34 XL 2', '2026-09-15 09:10', 41, 15, 1002, '', '']));
        $writer->close();

        $this->upload(new UploadedFile($path, 'trips.xlsx', null, null, true))->assertSessionHasNoErrors();
        $batch = $this->latestBatch();
        $this->assertEquals(['vehicle' => 0, 'port_measured_at' => 1, 'port_gross' => 2, 'port_tare' => 3, 'port_ticket' => 4, 'dest_measured_at' => 5, 'dest_net' => 6], $batch->mapping);

        $this->validateBatch($batch, ['date_format' => 'Y-m-d H:i', 'decimal_separator' => '.'])->assertSessionHasNoErrors();
        $rows = $this->rows($batch);
        $this->assertSame(ImportRowStatus::Valid, $rows[2]->status, implode(' ', $rows[2]->errors ?? []));
        $this->assertSame('2026-09-15 06:00:00', $rows[2]->data['port_measured_at']);
        $this->assertSame('25250.000', $rows[2]->data['port_net_base']);
        $this->assertSame('1001', $rows[2]->data['port_ticket']);
        $this->assertSame(ImportRowStatus::Valid, $rows[3]->status, implode(' ', $rows[3]->errors ?? []));

        $this->actingAs($this->coordinator)->post("/trip-imports/{$batch->ulid}/commit");
        $this->assertSame(2, $batch->fresh()?->imported_rows);
        $delivered = $this->tenant()->runForCompany($this->atlas, fn () => TransportLeg::query()->where('vehicle_identifier', '34XL1')->with('measurements')->sole());
        $this->assertSame('25200.000', $delivered->measurementAt(MeasurementPoint::WeighbridgeDestination)?->quantity_base);
    }

    #[Test]
    public function mapping_and_file_problems_are_reported(): void
    {
        $this->upload(UploadedFile::fake()->createWithContent('trips.csv', "%PDF-1.4\n1 0 obj<<>>endobj\n%%EOF"))->assertSessionHasErrors(['file' => __('imports.errors.file_type')]);
        $this->upload($this->csv("Plaka;Yükleme Tarihi\n"))->assertSessionHasErrors(['file' => __('imports.errors.empty')]);
        $this->assertSame(0, $this->tenant()->runForCompany($this->atlas, fn () => ImportBatch::query()->count()));

        $this->upload($this->csv())->assertSessionHasNoErrors();
        $batch = $this->latestBatch();
        $mapping = $batch->mapping;

        $this->validateBatch($batch, ['mapping' => [...$mapping, 'vehicle' => '']])
            ->assertSessionHasErrors(['mapping.vehicle' => __('imports.errors.required_column', ['field' => __('imports.fields.vehicle')])]);
        $this->validateBatch($batch, ['mapping' => [...$mapping, 'trailer' => 0]])->assertSessionHasErrors(['mapping' => __('imports.errors.column_twice')]);
        $this->validateBatch($batch, ['mapping' => [...$mapping, 'trailer' => 99]])->assertSessionHasErrors('mapping.trailer');
        $this->assertSame(ImportStatus::Uploaded, $batch->fresh()?->status);

        // Wrong date format chosen: every row reports it, nothing becomes valid.
        $this->validateBatch($batch, ['date_format' => 'm/d/Y H:i'])->assertSessionHasNoErrors();
        $this->assertSame(0, $batch->fresh()?->valid_rows);
    }

    #[Test]
    public function rows_refused_at_commit_are_counted_as_failed(): void
    {
        $this->upload($this->csv())->assertSessionHasNoErrors();
        $batch = $this->latestBatch();
        $this->validateBatch($batch)->assertSessionHasNoErrors();

        $this->tenant()->runForCompany($this->atlas, fn () => $this->operation->forceFill(['status' => OperationStatus::Closed])->save());
        $this->actingAs($this->coordinator)->post("/trip-imports/{$batch->ulid}/commit");

        $batch = $batch->fresh();
        $this->assertSame(ImportStatus::Completed, $batch?->status);
        $this->assertSame([0, 2], [$batch->imported_rows, $batch->failed_rows]);
        $this->assertSame([__('trips.errors.operation_not_open')], $this->rows($batch)[2]->errors);
    }

    #[Test]
    public function imports_require_the_import_permission_and_stay_inside_the_tenant(): void
    {
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get("/operations/{$this->operation->ulid}/trips/imports")->assertForbidden();
        $this->upload($this->csv(), $field)->assertForbidden();

        $this->upload($this->csv())->assertSessionHasNoErrors();
        $batch = $this->latestBatch();
        $this->actingAs($field)->get("/trip-imports/{$batch->ulid}")->assertForbidden();
        $this->actingAs($field)->post("/trip-imports/{$batch->ulid}/commit")->assertForbidden();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get("/trip-imports/{$batch->ulid}")->assertNotFound();
        $this->actingAs($intruder)->post("/trip-imports/{$batch->ulid}/validate", ['mapping' => $batch->mapping, 'unit' => 't', 'date_format' => 'd.m.Y H:i', 'decimal_separator' => ','])->assertNotFound();
        $this->actingAs($intruder)->post("/trip-imports/{$batch->ulid}/commit")->assertNotFound();
        $this->actingAs($intruder)->get("/trip-imports/{$batch->ulid}/errors.csv")->assertNotFound();
        $this->upload($this->csv(), $intruder)->assertNotFound();

        // The import file is evidence and cannot be deleted while a batch refers to it.
        $owner = $this->memberWithRole($this->atlas, SystemRole::Owner);
        $document = $this->tenant()->runForCompany($this->atlas, fn () => Document::query()->sole());
        $this->actingAs($owner)->from("/operations/{$this->operation->ulid}")->delete("/documents/{$document->ulid}")
            ->assertSessionHasErrors(['document' => __('documents.errors.in_use_as_evidence')]);
        $this->assertSame(ImportStatus::Uploaded, $batch->fresh()?->status);
    }
}
