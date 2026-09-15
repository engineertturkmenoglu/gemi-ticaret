<?php

declare(strict_types=1);

namespace Tests\Feature\Documents;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Identity\Enums\Permission;
use App\Domain\Identity\Enums\SystemRole;
use App\Domain\Operation\Enums\OperationStatus;
use App\Models\Commodity;
use App\Models\Company;
use App\Models\Document;
use App\Models\Operation;
use App\Models\Port;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\ReferenceCommoditiesSeeder;
use Database\Seeders\ReferencePortsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class DocumentTest extends TestCase
{
    use RefreshDatabase;

    private Company $atlas;

    private User $operations;

    private Operation $operation;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('documents');
        $this->seed([ReferencePortsSeeder::class, ReferenceCommoditiesSeeder::class]);
        $this->atlas = Company::factory()->create();
        $this->operations = $this->memberWithRole($this->atlas, SystemRole::OperationsManager);
        $this->operation = $this->operationFor($this->atlas, 'Aurora');
    }

    private function operationFor(Company $company, string $title): Operation
    {
        [$coal, $from, $to] = $this->tenant()->runAsSystem(fn () => [
            Commodity::query()->where('name', 'Steam coal')->sole(),
            Port::query()->where('unlocode', 'ITTAR')->sole(),
            Port::query()->where('unlocode', 'TRISK')->sole(),
        ]);

        return $this->tenant()->runForCompany($company, function () use ($coal, $from, $to, $title): Operation {
            $operation = new Operation(['title' => $title, 'commodity_id' => $coal->id, 'load_port_id' => $from->id, 'discharge_port_id' => $to->id]);
            $operation->forceFill(['reference' => 'OP-'.$title, 'status' => OperationStatus::Draft, 'status_changed_at' => now()])->save();

            return $operation;
        });
    }

    private function pdf(string $name = 'bill-of-lading.pdf', string $body = 'Aurora BL 18500 MT'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\n% {$body}\ntrailer<<>>\n%%EOF");
    }

    private function upload(Operation $operation, UploadedFile $file, ?User $actor = null, string $type = 'bill_of_lading'): TestResponse
    {
        return $this->actingAs($actor ?? $this->operations)->from("/operations/{$operation->ulid}")->post('/documents', [
            'documentable_type' => 'operation',
            'documentable' => $operation->ulid,
            'document_type' => $type,
            'file' => $file,
        ]);
    }

    private function document(): Document
    {
        return $this->tenant()->runForCompany($this->atlas, fn () => Document::query()->latest('id')->firstOrFail());
    }

    #[Test]
    public function a_document_is_stored_privately_with_its_fingerprint(): void
    {
        $file = $this->pdf();
        $expectedHash = hash_file('sha256', (string) $file->getRealPath());

        $this->upload($this->operation, $file)->assertSessionHasNoErrors()->assertRedirect("/operations/{$this->operation->ulid}");

        $document = $this->document();
        $this->assertSame('application/pdf', $document->mime_type);
        $this->assertSame($expectedHash, $document->sha256);
        $this->assertSame('bill-of-lading.pdf', $document->original_filename);
        $this->assertStringStartsWith($this->atlas->ulid.'/', $document->storage_path);
        $this->assertStringNotContainsString('bill-of-lading', $document->storage_path);
        Storage::disk('documents')->assertExists($document->storage_path);

        $this->actingAs($this->operations)->get("/operations/{$this->operation->ulid}")->assertOk()->assertSee('bill-of-lading.pdf')->assertSee(__('documents.types.bill_of_lading'));
    }

    #[Test]
    public function downloads_are_authorized_audited_and_served_with_safe_headers(): void
    {
        $this->upload($this->operation, $this->pdf('BL "final"\\copy.pdf'))->assertSessionHasNoErrors();
        $document = $this->document();

        $response = $this->actingAs($this->operations)->get("/documents/{$document->ulid}/download")->assertOk();

        $this->assertSame(hash('sha256', $response->streamedContent()), $document->sha256);
        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertStringContainsString('attachment', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringNotContainsString('\\', (string) $response->headers->get('Content-Disposition'));
        $this->assertCount(1, $this->auditEntries(AuditEvent::DocumentDownloaded));
    }

    #[Test]
    public function another_companys_document_cannot_be_downloaded_listed_attached_or_removed(): void
    {
        $rival = Company::factory()->create();
        $rivalOps = $this->memberWithRole($rival, SystemRole::OperationsManager);
        $rivalOperation = $this->operationFor($rival, 'RivalOp');
        $this->upload($rivalOperation, $this->pdf('rival-secret-contract.pdf', 'secret'), $rivalOps)->assertSessionHasNoErrors();
        $foreign = $this->tenant()->runForCompany($rival, fn () => Document::query()->sole());

        $this->actingAs($this->operations)->get("/documents/{$foreign->ulid}/download")->assertNotFound();
        $this->actingAs($this->operations)->delete("/documents/{$foreign->ulid}")->assertNotFound();
        // Uploading into a foreign operation by guessing its ULID.
        $this->upload($rivalOperation, $this->pdf('injected.pdf'))->assertNotFound();
        $this->actingAs($this->operations)->get("/operations/{$this->operation->ulid}")->assertDontSee('rival-secret-contract.pdf');

        $this->assertNull($this->tenant()->runAsSystem(fn () => $foreign->fresh()?->deleted_at));
        $this->assertSame(1, $this->tenant()->runAsSystem(fn () => Document::query()->count()));
    }

    #[Test]
    public function storage_paths_are_not_reachable_over_http(): void
    {
        $this->upload($this->operation, $this->pdf())->assertSessionHasNoErrors();
        $document = $this->document();

        $this->actingAs($this->operations)->get('/storage/'.$document->storage_path)->assertNotFound();
        $this->actingAs($this->operations)->get('/documents/'.$document->storage_path)->assertNotFound();
    }

    #[Test]
    public function permissions_and_parent_access_both_apply(): void
    {
        $this->upload($this->operation, $this->pdf())->assertSessionHasNoErrors();
        $document = $this->document();

        $archivistRole = $this->tenant()->runForCompany($this->atlas, function (): Role {
            $role = new Role(['name' => 'Archivist', 'guard_name' => 'web']);
            $role->forceFill(['company_id' => $this->atlas->id, 'is_system' => false])->save();
            $role->syncPermissions([Permission::DocumentsView->value]);

            return $role;
        });
        $finance = $this->memberWithRole($this->atlas, $archivistRole);                  // documents.view but no operations.view
        $field = $this->memberWithRole($this->atlas, SystemRole::FieldOperator);     // operations.view + upload, no documents.view
        $executive = $this->memberWithRole($this->atlas, SystemRole::Executive);     // operations.view, no documents at all

        $this->actingAs($finance)->get("/documents/{$document->ulid}/download")->assertForbidden();
        $this->actingAs($field)->get("/documents/{$document->ulid}/download")->assertForbidden();
        $this->upload($this->operation, $this->pdf('ticket.pdf', 'ticket 42'), $field, 'weighbridge_ticket')->assertSessionHasNoErrors();
        $this->upload($this->operation, $this->pdf('exec.pdf', 'exec'), $executive)->assertForbidden();
        $this->actingAs($this->operations)->delete("/documents/{$document->ulid}")->assertForbidden();
    }

    #[Test]
    public function dangerous_empty_oversized_and_duplicate_files_are_rejected(): void
    {
        $disguised = UploadedFile::fake()->createWithContent('invoice.pdf', "<?php system(\$_GET['c']); ?>");
        $this->upload($this->operation, $disguised)->assertSessionHasErrors(['file' => __('documents.errors.type_not_allowed')]);

        $html = UploadedFile::fake()->createWithContent('survey.html', '<html><script>alert(1)</script></html>');
        $this->upload($this->operation, $html)->assertSessionHasErrors('file');

        $this->upload($this->operation, UploadedFile::fake()->create('huge.pdf', 26 * 1024, 'application/pdf'))->assertSessionHasErrors('file');

        $this->upload($this->operation, $this->pdf())->assertSessionHasNoErrors();
        $this->upload($this->operation, $this->pdf('renamed-copy.pdf'))->assertSessionHasErrors(['file' => __('documents.errors.duplicate')]);

        $this->assertSame(1, $this->tenant()->runForCompany($this->atlas, fn () => Document::query()->count()));
        $this->assertCount(1, Storage::disk('documents')->allFiles());
    }

    #[Test]
    public function removal_is_soft_audited_and_keeps_the_evidence_file(): void
    {
        $owner = $this->memberWithRole($this->atlas, SystemRole::Owner);
        $this->upload($this->operation, $this->pdf())->assertSessionHasNoErrors();
        $document = $this->document();

        $this->actingAs($owner)->delete("/documents/{$document->ulid}")->assertRedirect();

        $this->assertSoftDeleted('documents', ['id' => $document->id]);
        Storage::disk('documents')->assertExists($document->storage_path);
        $this->assertCount(1, $this->auditEntries(AuditEvent::ModelDeleted)->where('subject_type', 'document'));
        $this->actingAs($owner)->get("/documents/{$document->ulid}/download")->assertNotFound();
    }

    #[Test]
    public function a_tampered_file_is_refused_and_recorded(): void
    {
        $this->upload($this->operation, $this->pdf())->assertSessionHasNoErrors();
        $document = $this->document();

        Storage::disk('documents')->put($document->storage_path, '%PDF-1.4 altered quantity 17500 MT');

        $this->actingAs($this->operations)->get("/documents/{$document->ulid}/download")->assertStatus(409);
        $this->assertCount(1, $this->auditEntries(AuditEvent::DocumentIntegrityFailed));
        $this->assertCount(0, $this->auditEntries(AuditEvent::DocumentDownloaded));
    }
}
