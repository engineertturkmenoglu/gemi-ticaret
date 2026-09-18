<?php

declare(strict_types=1);

namespace Tests\Feature\Integrations;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Finance\Actions\SaveCost;
use App\Domain\Finance\DTOs\CostData;
use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\CostStatus;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Integrations\Actions\DeliverErpExport;
use App\Domain\Integrations\Actions\PrepareErpExport;
use App\Domain\Integrations\Enums\ErpExportKind;
use App\Domain\Integrations\Enums\ErpExportStatus;
use App\Domain\Integrations\Exceptions\IntegrationUnavailable;
use App\Domain\Integrations\Exceptions\NothingToExport;
use App\Domain\Integrations\Services\IntegrationLog;
use App\Domain\Invoicing\Actions\SaveInvoice;
use App\Domain\Invoicing\Actions\SaveInvoiceLine;
use App\Domain\Invoicing\Actions\TransitionInvoice;
use App\Domain\Invoicing\DTOs\InvoiceData;
use App\Domain\Invoicing\DTOs\InvoiceLineData;
use App\Domain\Invoicing\Enums\InvoiceDirection;
use App\Domain\Invoicing\Enums\InvoiceStage;
use App\Domain\Invoicing\Enums\InvoiceStatus;
use App\Domain\Operation\Enums\OperationStatus;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Counterparty;
use App\Models\CounterpartyTypeAssignment;
use App\Models\ErpExport;
use App\Models\ErpExportItem;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A record leaves for accounting once, a batch is kept exactly as it was sent, and re-sending sends the same
 * bytes rather than exporting anything again.
 */
final class ErpExportTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $owner;

    private Operation $operation;

    private Counterparty $carrier;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 09:00:00', 'UTC'));
        Storage::fake('exports');
        config(['cargoflow.integrations.erp_secret' => 'a-signing-secret', 'cargoflow.integrations.erp_endpoint' => '']);

        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create(['reporting_currency' => 'USD']);
        $this->owner = $this->memberWithRole($this->atlas, SystemRole::Owner);

        $this->operation = $this->tenant()->runForCompany($this->atlas, function (): Operation {
            [$coal, $taranto, $iskenderun] = [
                Commodity::query()->withoutGlobalScopes()->where('name', 'Steam coal')->sole(),
                Port::query()->withoutGlobalScopes()->where('unlocode', 'ITTAR')->sole(),
                Port::query()->withoutGlobalScopes()->where('unlocode', 'TRISK')->sole(),
            ];
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-ERP', 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();

            $this->carrier = Counterparty::factory()->create(['name' => 'Anadolu Lojistik', 'tax_number' => '1234567890']);
            (new CounterpartyTypeAssignment)->forceFill(['counterparty_id' => $this->carrier->id, 'type' => CounterpartyType::Carrier])->save();

            return $operation;
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function invoice(string $number, InvoiceStatus $status = InvoiceStatus::Received): void
    {
        $this->tenant()->runForCompany($this->atlas, function () use ($number, $status): void {
            $invoice = app(SaveInvoice::class)($this->owner, $this->operation, new InvoiceData(
                direction: InvoiceDirection::Payable, stage: InvoiceStage::Final, counterparty: $this->carrier,
                number: $number, issueDate: CarbonImmutable::parse('2026-09-15', 'UTC'), currency: 'USD',
            ));
            app(SaveInvoiceLine::class)($invoice, new InvoiceLineData(CostCategory::InlandTransport, 'Haulage', '1200'));

            // A payable invoice walks draft → received → approved; the test says where to stop.
            $transition = app(TransitionInvoice::class);
            $transition($this->owner, $invoice, InvoiceStatus::Received);
            if ($status !== InvoiceStatus::Received) {
                $transition($this->owner, $invoice->fresh(), $status);
            }
        });
    }

    private function cost(string $description, CostStatus $status): void
    {
        $this->tenant()->runForCompany($this->atlas, fn () => app(SaveCost::class)($this->owner, $this->operation, new CostData(
            category: CostCategory::PortCharges, status: $status, description: $description, amount: '2500', currency: 'USD',
            incurredOn: CarbonImmutable::parse('2026-09-15', 'UTC'), counterparty: $this->carrier,
        )));
    }

    private function prepare(ErpExportKind $kind = ErpExportKind::Invoices): ErpExport
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => app(PrepareErpExport::class)(
            $this->owner, $kind, CarbonImmutable::parse('2026-09-01', 'UTC'), CarbonImmutable::parse('2026-09-30', 'UTC'),
        ));
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(ErpExport $export): array
    {
        return (array) json_decode((string) Storage::disk('exports')->get($export->storage_path), true, 512, JSON_THROW_ON_ERROR);
    }

    #[Test]
    public function only_settled_records_leave_and_the_batch_is_kept_as_it_was_built(): void
    {
        $this->invoice('AL-1', InvoiceStatus::Received);   // not settled: stays behind
        $this->invoice('AL-2', InvoiceStatus::Approved);

        $export = $this->prepare();

        $this->assertSame([ErpExportKind::Invoices, ErpExportStatus::Prepared, 1], [$export->kind, $export->status, $export->item_count]);
        $payload = $this->payload($export);
        $this->assertSame('cargoflow.erp@1', $payload['format']);
        $this->assertSame(['AL-2'], array_column($payload['items'], 'number'), 'A received invoice is not an approved one.');
        $this->assertSame('1200.0000', $payload['items'][0]['lines'][0]['amount'], 'Money leaves as the decimal string it is stored as.');
        $this->assertSame('OP-ERP', $payload['items'][0]['operation']);

        // The digest is of exactly the bytes on disk, and the signature is over the same bytes.
        $body = (string) Storage::disk('exports')->get($export->storage_path);
        $this->assertSame(hash('sha256', $body), $export->checksum);
        $this->assertSame(hash_hmac('sha256', $body, 'a-signing-secret'), $export->signature);
        $this->assertSame(strlen($body), $export->size_bytes);
    }

    #[Test]
    public function a_record_leaves_once_however_often_a_batch_is_prepared(): void
    {
        $this->invoice('AL-2', InvoiceStatus::Approved);
        $first = $this->prepare();
        $this->assertSame(1, $first->item_count);

        try {
            $this->prepare();
            $this->fail('Everything settled has already gone.');
        } catch (NothingToExport $empty) {
            $this->assertSame('integrations.erp.nothing', $empty->translationKey);
        }

        // A new invoice goes in the next batch, and only that one.
        $this->invoice('AL-3', InvoiceStatus::Approved);
        $second = $this->prepare();
        $this->assertSame(['AL-3'], array_column($this->payload($second)['items'], 'number'));
        $this->assertSame(2, $this->tenant()->runForCompany($this->atlas, fn () => ErpExportItem::query()->count()));

        // Cost lines are their own stream: confirmed and settled go, estimated does not.
        $this->cost('Port dues', CostStatus::Confirmed);
        $this->cost('Survey', CostStatus::Estimated);
        $costs = $this->prepare(ErpExportKind::Costs);
        $this->assertSame(['Port dues'], array_column($this->payload($costs)['items'], 'description'));
    }

    #[Test]
    public function sending_again_sends_the_same_bytes_and_never_re_exports(): void
    {
        $this->invoice('AL-2', InvoiceStatus::Approved);
        $export = $this->prepare();
        $body = (string) Storage::disk('exports')->get($export->storage_path);

        $http = new Http;
        $http->fake(['*' => $http->response(['ok' => true])]);
        config(['cargoflow.integrations.erp_endpoint' => 'https://erp.test/batches']);
        $deliver = new DeliverErpExport($http, $this->app->make('filesystem'), $this->app->make(IntegrationLog::class));

        $this->tenant()->runForCompany($this->atlas, function () use ($deliver, $export): void {
            $deliver($export, $this->owner);
            $deliver($export->fresh(), $this->owner);
        });

        $delivered = $export->fresh();
        $this->assertSame([ErpExportStatus::Delivered, 2], [$delivered?->status, $delivered?->delivery_attempts]);
        $this->assertSame(1, $this->tenant()->runForCompany($this->atlas, fn () => ErpExportItem::query()->count()), 'Re-sending exports nothing.');

        $http->assertSent(fn (Request $request): bool => $request->url() === 'https://erp.test/batches'
            && $request->body() === $body
            && $request->hasHeader('X-Cargoflow-Signature', $export->signature)
            && $request->hasHeader('X-Cargoflow-Export', $export->ulid));
    }

    #[Test]
    public function a_failed_delivery_is_recorded_and_the_batch_can_be_sent_again(): void
    {
        $this->invoice('AL-2', InvoiceStatus::Approved);
        $export = $this->prepare();

        $http = new Http;
        $http->fake(['*' => $http->response('no', 500)]);
        config(['cargoflow.integrations.erp_endpoint' => 'https://erp.test/batches']);
        $deliver = new DeliverErpExport($http, $this->app->make('filesystem'), $this->app->make(IntegrationLog::class));

        try {
            $this->tenant()->runForCompany($this->atlas, fn () => $deliver($export, $this->owner));
            $this->fail('A failing endpoint must reach the caller.');
        } catch (IntegrationUnavailable $failure) {
            $this->assertSame('integrations.errors.transport', $failure->reasonKey);
        }

        $failed = $export->fresh();
        $this->assertSame([ErpExportStatus::Failed, 1, 'HTTP 500'], [$failed?->status, $failed?->delivery_attempts, $failed?->error_detail]);

        // With no endpoint at all, delivery is refused rather than silently skipped.
        config(['cargoflow.integrations.erp_endpoint' => '']);
        $offline = $failed;
        $offline?->forceFill(['endpoint' => null])->save();
        $deliverOffline = $this->app->make(DeliverErpExport::class);
        try {
            $this->tenant()->runForCompany($this->atlas, fn () => $deliverOffline($offline, $this->owner));
            $this->fail('Without an endpoint there is nowhere to deliver.');
        } catch (IntegrationUnavailable $failure) {
            $this->assertSame('integrations.errors.not_configured', $failure->reasonKey);
        }
    }

    #[Test]
    public function preparing_needs_the_integrations_right_and_the_list_needs_finance(): void
    {
        $this->invoice('AL-2', InvoiceStatus::Approved);

        $finance = $this->memberWithRole($this->atlas, SystemRole::FinanceManager);
        $this->actingAs($finance)->get('/erp-exports')->assertOk()->assertDontSee('data-prepare', false);
        $this->actingAs($finance)->post('/erp-exports', ['kind' => 'invoices', 'from' => '2026-09-01', 'to' => '2026-09-30'])->assertForbidden();

        $operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->actingAs($operations)->get('/erp-exports')->assertForbidden();

        $this->actingAs($this->owner)->from('/erp-exports')
            ->post('/erp-exports', ['kind' => 'invoices', 'from' => '2026-09-01', 'to' => '2026-09-30'])
            ->assertSessionHas('status');

        $export = $this->tenant()->runForCompany($this->atlas, fn () => ErpExport::query()->sole());
        $this->actingAs($finance)->get("/erp-exports/{$export->ulid}/download")->assertOk()
            ->assertHeader('X-Cargoflow-Checksum', $export->checksum);

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get("/erp-exports/{$export->ulid}/download")->assertNotFound();
    }
}
