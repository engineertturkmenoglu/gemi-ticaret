<?php

declare(strict_types=1);

namespace Tests\Feature\Integrations;

use App\Domain\Document\Enums\DocumentType;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Integrations\Enums\InboundStatus;
use App\Domain\Integrations\Services\InboundAddress;
use App\Domain\Operation\Enums\OperationStatus;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Document;
use App\Models\InboundAttachment;
use App\Models\InboundMessage;
use App\Models\Operation;
use App\Models\Port;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Documents forwarded by e-mail: a message naming exactly one operation files itself, anything else waits for a
 * person, and the webhook opens only for the mail provider's shared secret.
 */
final class InboundMailTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $operations;

    private Operation $operation;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-09-17 09:00:00', 'UTC'));
        Storage::fake('documents');
        Storage::fake('inbound');
        config(['cargoflow.integrations.inbound_domain' => 'inbound.cargoflow.test', 'cargoflow.integrations.inbound_secret' => 'a-shared-secret']);

        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);

        $this->operation = $this->tenant()->runForCompany($this->atlas, function (): Operation {
            [$coal, $taranto, $iskenderun] = [
                Commodity::query()->withoutGlobalScopes()->where('name', 'Steam coal')->sole(),
                Port::query()->withoutGlobalScopes()->where('unlocode', 'ITTAR')->sole(),
                Port::query()->withoutGlobalScopes()->where('unlocode', 'TRISK')->sole(),
            ];
            $operation = new Operation(['commodity_id' => $coal->id, 'load_port_id' => $taranto->id, 'discharge_port_id' => $iskenderun->id]);
            $operation->forceFill(['reference' => 'OP-2026-0001', 'status' => OperationStatus::Discharging, 'status_changed_at' => now()])->save();

            return $operation;
        });
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function address(): string
    {
        return (string) $this->app->make(InboundAddress::class)->for($this->atlas);
    }

    private function pdf(string $name = 'bill-of-lading.pdf', string $body = 'Aurora BL 18500 MT'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\n% {$body}\ntrailer<<>>\n%%EOF");
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function deliver(array $payload, ?string $secret = 'a-shared-secret'): TestResponse
    {
        return $this->withHeaders($secret === null ? [] : ['X-Cargoflow-Secret' => $secret])
            ->post('/webhooks/inbound-mail', array_merge([
                'to' => $this->address(),
                'from' => 'agent@hatay-agency.example',
                'from_name' => 'Onur Aydın',
                'subject' => 'Documents for OP-2026-0001',
                'text' => 'Please find the bill of lading attached.',
                'attachments' => [$this->pdf()],
            ], $payload));
    }

    private function message(): InboundMessage
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => InboundMessage::query()->with('attachments')->latest('id')->firstOrFail());
    }

    #[Test]
    public function a_message_naming_one_operation_files_itself(): void
    {
        $this->deliver([])->assertStatus(202)->assertJson(['status' => 'filed', 'operation' => 'OP-2026-0001']);

        $message = $this->message();
        $this->assertSame([InboundStatus::Filed, 'OP-2026-0001', $this->operation->id, 1], [
            $message->status, $message->matched_reference, $message->operation_id, $message->attachment_count,
        ]);
        $this->assertSame('agent@hatay-agency.example', $message->from_address);

        $document = $this->tenant()->runForCompany($this->atlas, fn () => Document::query()->sole());
        $this->assertSame(['bill-of-lading.pdf', 'application/pdf', DocumentType::Other, null], [
            $document->original_filename, $document->mime_type, $document->document_type, $document->uploaded_by_user_id,
        ]);
        $this->assertStringContainsString('agent@hatay-agency.example', (string) $document->notes, 'The document says where it came from.');
        $this->assertSame($this->operation->id, $document->documentable_id);

        // The held copy is gone once it is a document.
        $attachment = $this->tenant()->runForCompany($this->atlas, fn () => InboundAttachment::query()->firstOrFail());
        $this->assertSame([InboundStatus::Filed, $document->id], [$attachment->status, $attachment->document_id]);
        Storage::disk('inbound')->assertMissing($attachment->storage_path);
    }

    #[Test]
    public function an_unmatched_or_ambiguous_message_waits_for_a_person(): void
    {
        $this->deliver(['subject' => 'Some papers', 'text' => 'No reference here.'])
            ->assertStatus(202)->assertJson(['status' => 'pending', 'operation' => null]);
        $this->assertNull($this->message()->matched_reference);

        // Two references is not a choice this system may make for anyone.
        $this->tenant()->runForCompany($this->atlas, function (): void {
            $second = $this->operation->replicate(['reference']);
            $second->forceFill(['reference' => 'OP-2026-0002'])->save();
        });
        $this->deliver(['subject' => 'OP-2026-0001 and OP-2026-0002', 'message_id' => 'two-refs'])->assertStatus(202);
        $ambiguous = $this->message();
        $this->assertSame([InboundStatus::Pending, null], [$ambiguous->status, $ambiguous->operation_id]);
        $this->assertSame('OP-2026-0001, OP-2026-0002', $ambiguous->matched_reference);

        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(0, Document::query()->count()));

        // A person files it, and only then is it a document.
        $this->actingAs($this->operations)->get('/inbound-mail')->assertOk()
            ->assertSee('data-ambiguous', false)
            ->assertSee('OP-2026-0001, OP-2026-0002');

        $this->actingAs($this->operations)->from('/inbound-mail')
            ->post("/inbound-mail/{$ambiguous->ulid}/file", ['operation' => $this->operation->ulid, 'document_type' => 'bill_of_lading'])
            ->assertSessionHas('status', __('integrations.inbound.filed', ['reference' => 'OP-2026-0001']));

        $document = $this->tenant()->runForCompany($this->atlas, fn () => Document::query()->sole());
        $this->assertSame(DocumentType::BillOfLading, $document->document_type);
        $this->assertSame($this->operations->id, $this->message()->handled_by_user_id);
    }

    #[Test]
    public function the_webhook_opens_only_for_the_shared_secret_and_a_known_address(): void
    {
        $this->deliver([], secret: null)->assertStatus(401);
        $this->deliver([], secret: 'wrong')->assertStatus(401);
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(0, InboundMessage::query()->count()));

        // An address nobody owns is accepted and dropped: a sender learns nothing from the answer.
        $this->deliver(['to' => 'atlas.'.str_repeat('0', 32).'@inbound.cargoflow.test'])
            ->assertStatus(202)->assertJson(['status' => 'ignored']);
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(0, InboundMessage::query()->count()));

        // With no secret configured the door stays shut rather than opening to everyone.
        config(['cargoflow.integrations.inbound_secret' => '']);
        $this->deliver([], secret: '')->assertStatus(401);
    }

    #[Test]
    public function a_retried_delivery_is_not_a_second_message_and_a_rejected_file_says_why(): void
    {
        $this->deliver(['message_id' => 'provider-abc'])->assertStatus(202);
        $this->deliver(['message_id' => 'provider-abc'])->assertStatus(202);
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(1, InboundMessage::query()->count()));

        // A file type the document store refuses is held, marked and never becomes a document.
        $this->deliver([
            'message_id' => 'provider-def',
            'subject' => 'OP-2026-0001 spreadsheet',
            'attachments' => [UploadedFile::fake()->createWithContent('macro.exe', "MZ\x90\x00binary")],
        ])->assertStatus(202);

        $attachment = $this->tenant()->runForCompany($this->atlas, fn () => InboundAttachment::query()->latest('id')->firstOrFail());
        $this->assertSame(InboundStatus::Discarded, $attachment->status);
        $this->assertSame('documents.errors.type_not_allowed', $attachment->rejected_reason);
        $this->tenant()->runForCompany($this->atlas, fn () => $this->assertSame(1, Document::query()->count(), 'Only the PDF became a document.'));
    }

    #[Test]
    public function the_queue_follows_permissions_and_stays_inside_the_tenant(): void
    {
        $this->deliver(['subject' => 'No reference'])->assertStatus(202);
        $message = $this->message();

        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);
        $this->actingAs($field)->get('/inbound-mail')->assertForbidden();

        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);
        $this->actingAs($executive)->get('/inbound-mail')->assertForbidden();

        $rival = Company::factory()->create();
        $intruder = $this->memberWithRole($rival, SystemRole::Owner);
        $this->actingAs($intruder)->get('/inbound-mail')->assertOk()->assertSee(__('integrations.inbound.empty'));
        $this->actingAs($intruder)->post("/inbound-mail/{$message->ulid}/discard")->assertNotFound();

        $this->actingAs($this->operations)->from('/inbound-mail')
            ->post("/inbound-mail/{$message->ulid}/discard", ['note' => 'Marketing e-mail.'])
            ->assertSessionHas('status', __('integrations.inbound.discarded'));
        $this->assertSame(InboundStatus::Discarded, $this->message()->status);
    }
}
