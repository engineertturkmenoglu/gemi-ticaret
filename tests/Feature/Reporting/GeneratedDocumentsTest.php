<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Cases\Actions\OpenCase;
use App\Domain\Cases\DTOs\CaseData;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Contract\Actions\LinkContractToOperation;
use App\Domain\Contract\Actions\SaveContract;
use App\Domain\Contract\DTOs\ContractData;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Document\Actions\StoreDocument;
use App\Domain\Document\Enums\DocumentType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Laytime\Services\LaytimeWorkbench;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reporting\Documents\ClaimPack;
use App\Domain\Reporting\Documents\VoyageCloseOut;
use App\Domain\Sof\Actions\RecordSofEvent;
use App\Domain\Sof\DTOs\SofEventData;
use App\Domain\Sof\Enums\PortSide;
use App\Models\AuditLog;
use App\Models\CaseFile;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\Operation;
use App\Models\Port;
use App\Models\SofEventType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Database\Seeders\ReferenceSofEventTypesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use ZipArchive;

/**
 * Documents generated from the records: the close-out report, the laytime statement and the claim pack. Each is a
 * reading of figures the reader may already open, behind the reports-export right, and never another company's.
 */
final class GeneratedDocumentsTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $commercial;

    private Operation $operation;

    private CaseFile $case;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-15 12:00:00', 'UTC'));
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class, ReferenceSofEventTypesSeeder::class]);
        $this->atlas = Company::factory()->create(['reporting_currency' => 'USD']);
        $this->commercial = $this->memberWithRole($this->atlas, SystemRole::CommercialManager);

        [$coal, $taranto, $iskenderun] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        $this->tenant()->runForCompany($this->atlas, function () use ($coal, $taranto, $iskenderun): void {
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-DOC', 'status' => OperationStatus::Completed, 'status_changed_at' => now(),
                'bl_quantity_base' => '10000000.000', 'bl_quantity_original' => '10000', 'bl_quantity_unit' => 't'])->save();
            $type = fn (string $code) => SofEventType::query()->whereNull('company_id')->where('code', $code)->sole();
            foreach ([['nor_tendered', '2026-09-07 05:00', null], ['commenced_cargo', '2026-09-07 12:00', null], ['weather_stoppage', '2026-09-07 20:00', '2026-09-07 23:00'], ['completed_cargo', '2026-09-09 17:00', null]] as [$code, $at, $end]) {
                app(RecordSofEvent::class)($this->commercial, $operation, new SofEventData($type($code), PortSide::Discharge, CarbonImmutable::parse($at, 'UTC'), $end ? CarbonImmutable::parse($end, 'UTC') : null, DataConfidence::Confirmed));
            }

            $owner = Counterparty::factory()->create(['name' => 'Aurora Maritime']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $owner->id, 'type' => CounterpartyType::Shipowner])->save();
            $charter = app(SaveContract::class)(new ContractData(type: ContractType::VoyageCharter, reference: 'CP-DOC', status: ContractStatus::Active, counterparty: $owner,
                dischargeRate: '5000', dischargeRateUnit: UnitOfMeasure::MetricTonne, laytimeBasis: LaytimeBasis::Shinc, noticeTimeHours: 6,
                demurrageRatePerDay: '12000', despatchRatePerDay: '6000', demurrageCurrency: 'USD', claimTimeBarDays: 90));
            app(LinkContractToOperation::class)->link($this->commercial, $charter, $operation);

            $buyer = Counterparty::factory()->create(['name' => 'Iskenderun Steel Works']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $buyer->id, 'type' => CounterpartyType::Buyer])->save();
            $sale = app(SaveContract::class)(new ContractData(type: ContractType::Sales, reference: 'SAL-DOC', status: ContractStatus::Active, counterparty: $buyer, commodity: $coal,
                priceBasis: PriceBasis::Fixed, unitPrice: '132.5000', priceCurrency: 'USD', priceUnit: UnitOfMeasure::MetricTonne));
            app(LinkContractToOperation::class)->link($this->commercial, $sale, $operation);

            $this->case = app(OpenCase::class)($this->commercial, $operation, new CaseData(
                type: CaseType::Demurrage, title: 'Demurrage OP-DOC', currency: 'USD', counterparty: $owner, amountClaimed: '1500', direction: ClaimDirection::Receivable,
                timeBarOn: CarbonImmutable::parse('2026-12-08', 'UTC'),
            ));
            app(StoreDocument::class)($this->commercial, $this->case, UploadedFile::fake()->createWithContent('sof.pdf', "%PDF-1.4\n% statement of facts\n"), DocumentType::StatementOfFacts, 'Signed SOF');

            $this->operation = $operation;
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function the_close_out_report_and_laytime_statement_are_pdfs_for_readers_who_may_export(): void
    {
        $close = $this->actingAs($this->commercial)->get("/operations/{$this->operation->ulid}/close-out.pdf")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringStartsWith('%PDF-', (string) $close->getContent());
        $this->assertStringContainsString('op-doc-', (string) $close->headers->get('Content-Disposition'));

        $statement = $this->actingAs($this->commercial)->get("/operations/{$this->operation->ulid}/laytime/statement.pdf")->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF-', (string) $statement->getContent());

        // The buttons appear where the reader stands.
        $this->actingAs($this->commercial)->get("/operations/{$this->operation->ulid}")->assertSee('data-close-out', false);
        $this->actingAs($this->commercial)->get("/operations/{$this->operation->ulid}/laytime")->assertSee('data-laytime-statement', false);
        $this->actingAs($this->commercial)->get("/cases/{$this->case->ulid}")->assertSee('data-claim-pack', false);
    }

    #[Test]
    public function a_reader_without_the_export_right_gets_neither_the_document_nor_the_button(): void
    {
        $port = $this->memberWithRole($this->atlas, SystemRole::PortOperator);

        $this->actingAs($port)->get("/operations/{$this->operation->ulid}/close-out.pdf")->assertForbidden();
        $this->actingAs($port)->get("/operations/{$this->operation->ulid}/laytime/statement.pdf")->assertForbidden();
        $this->actingAs($port)->get("/operations/{$this->operation->ulid}")->assertOk()->assertDontSee('data-close-out', false);
    }

    #[Test]
    public function money_is_written_only_for_a_reader_allowed_to_see_money(): void
    {
        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $render = fn (User $reader): string => $this->tenant()->runForCompany($this->atlas, fn () => view('pdf.close-out', [
            ...app(VoyageCloseOut::class)->for($this->operation->fresh() ?? $this->operation, $reader),
            'pdfMeta' => ['title' => 'Close-out', 'reference' => 'OP-DOC', 'company' => $this->atlas->name, 'generatedAt' => CarbonImmutable::now(), 'zone' => 'UTC'],
        ])->render());

        $withMoney = $render($this->commercial);
        $this->assertStringContainsString(__('documents.pdf.close_out.pnl'), $withMoney);
        $this->assertStringContainsString('$132.50', $withMoney);
        $this->assertStringContainsString('CP-DOC', $withMoney);

        $withoutMoney = $render($operations);
        $this->assertStringNotContainsString(__('documents.pdf.close_out.pnl'), $withoutMoney);
        $this->assertStringNotContainsString(__('documents.pdf.close_out.costs'), $withoutMoney);
        $this->assertStringNotContainsString('$132.50', $withoutMoney);
        $this->assertStringContainsString(__('documents.pdf.close_out.laytime'), $withoutMoney);
    }

    #[Test]
    public function the_laytime_statement_carries_the_terms_the_time_sheet_and_the_result(): void
    {
        $html = $this->tenant()->runForCompany($this->atlas, function (): string {
            ['loaded' => $loaded, 'result' => $result] = app(LaytimeWorkbench::class)->for($this->operation, PortSide::Discharge);
            $this->assertNotNull($loaded);

            return view('pdf.laytime-statement', [
                'operation' => $this->operation->load(['vessel', 'commodity', 'dischargePort']), 'loaded' => $loaded, 'result' => $result,
                'side' => PortSide::Discharge, 'port' => $this->operation->portFor(PortSide::Discharge),
                'pdfMeta' => ['title' => 'Laytime statement', 'reference' => 'OP-DOC', 'company' => $this->atlas->name, 'generatedAt' => CarbonImmutable::now(), 'zone' => 'UTC'],
            ])->render();
        });

        $this->assertStringContainsString('CP-DOC', $html);
        $this->assertStringContainsString('Aurora Maritime', $html);
        $this->assertStringContainsString('$12,000.00', $html);
        $this->assertStringContainsString(__('documents.pdf.statement.time_sheet'), $html);
        $this->assertStringContainsString(__('documents.pdf.statement.signed_for', ['party' => 'Aurora Maritime']), $html);
    }

    #[Test]
    public function the_claim_pack_carries_the_cover_and_the_stored_documents_each_audited_as_a_download(): void
    {
        $this->actingAs($this->commercial)->get("/cases/{$this->case->ulid}/pack.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $response = $this->actingAs($this->commercial)->get("/cases/{$this->case->ulid}/pack.zip")->assertOk();
        $file = $response->baseResponse->getFile();
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($file->getPathname()) === true);
        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = (string) $zip->getNameIndex($i);
        }
        $this->assertSame(['00-case-2026-0001-claim-pack.pdf', '01-signed-sof.pdf'], $names);
        $this->assertStringStartsWith('%PDF-', (string) $zip->getFromIndex(0));
        $this->assertStringContainsString('statement of facts', (string) $zip->getFromIndex(1));
        $zip->close();

        $downloads = $this->tenant()->runForCompany($this->atlas, fn () => AuditLog::query()->where('event', AuditEvent::DocumentDownloaded->value)->get());
        $this->assertCount(1, $downloads);
        $this->assertSame('claim_pack', $downloads->first()?->metadata['via'] ?? null);
    }

    #[Test]
    public function the_claim_pack_lists_only_documents_the_reader_may_open(): void
    {
        $viewer = $this->memberWithRole($this->atlas, SystemRole::LogisticsCoordinator);

        $documents = $this->tenant()->runForCompany($this->atlas, fn () => app(ClaimPack::class)->documents($this->case->fresh() ?? $this->case, $this->commercial));
        $this->assertSame(['Signed SOF'], $documents->pluck('title')->all());

        // A logistics coordinator may read the claim but not export it.
        $this->actingAs($viewer)->get("/cases/{$this->case->ulid}/pack.pdf")->assertForbidden();
        $this->actingAs($viewer)->get("/cases/{$this->case->ulid}")->assertOk()->assertDontSee('data-claim-pack', false);
    }

    #[Test]
    public function another_company_reaches_none_of_them(): void
    {
        $intruder = $this->memberWithRole(Company::factory()->create(['reporting_currency' => 'USD']), SystemRole::Owner);

        $this->actingAs($intruder)->get("/operations/{$this->operation->ulid}/close-out.pdf")->assertNotFound();
        $this->actingAs($intruder)->get("/operations/{$this->operation->ulid}/laytime/statement.pdf")->assertNotFound();
        $this->actingAs($intruder)->get("/cases/{$this->case->ulid}/pack.pdf")->assertNotFound();
        $this->actingAs($intruder)->get("/cases/{$this->case->ulid}/pack.zip")->assertNotFound();
    }
}
