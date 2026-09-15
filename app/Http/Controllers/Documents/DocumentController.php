<?php

declare(strict_types=1);

namespace App\Http\Controllers\Documents;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Document\Actions\DeleteDocument;
use App\Domain\Document\Actions\StoreDocument;
use App\Domain\Document\Contracts\HasDocuments;
use App\Domain\Document\Enums\DocumentType;
use App\Domain\Document\Exceptions\DocumentRejected;
use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class DocumentController extends Controller
{
    /**
     * Morph aliases that accept documents. Anything else is rejected before any lookup.
     */
    private const array PARENTS = ['operation', 'contract', 'case_file'];

    public function store(Request $request, StoreDocument $store): RedirectResponse
    {
        $validated = $request->validate([
            'documentable_type' => ['required', Rule::in(self::PARENTS)],
            'documentable' => ['required', 'string', 'ulid'],
            'document_type' => ['required', Rule::enum(DocumentType::class)],
            'title' => ['nullable', 'string', 'max:200'],
            'file' => ['required', 'file', 'max:'.(StoreDocument::MAX_BYTES / 1024)],
        ]);

        $parent = $this->parent($validated['documentable_type'], $validated['documentable']);
        Gate::authorize('create', [Document::class, $parent]);

        /** @var User $user */
        $user = $request->user();

        try {
            $store($user, $parent, $request->file('file'), DocumentType::from($validated['document_type']), $validated['title'] ?? null);
        } catch (DocumentRejected $e) {
            return back()->withErrors(['file' => __($e->translationKey)]);
        }

        return back()->with('status', __('documents.flash.uploaded'));
    }

    public function download(Document $document, AuditLogger $audit): StreamedResponse|Response
    {
        Gate::authorize('view', $document);

        $disk = Storage::disk('documents');

        // Evidence integrity: the bytes served must still match the hash taken at upload.
        if (! $disk->exists($document->storage_path) || hash('sha256', (string) $disk->get($document->storage_path)) !== $document->sha256) {
            Log::critical('Document integrity check failed', ['document' => $document->ulid, 'company' => $document->company_id]);
            $audit->record(AuditEvent::DocumentIntegrityFailed, $document, metadata: ['sha256' => $document->sha256]);

            return response(__('documents.errors.integrity'), Response::HTTP_CONFLICT);
        }

        $audit->record(AuditEvent::DocumentDownloaded, $document, metadata: ['sha256' => $document->sha256]);

        return $disk->download($document->storage_path, $this->safeFilename($document->original_filename), [
            'Content-Type' => $document->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
        ]);
    }

    public function destroy(Document $document, DeleteDocument $delete): RedirectResponse
    {
        Gate::authorize('delete', $document);

        try {
            $delete($document);
        } catch (DocumentRejected $e) {
            return back()->withErrors(['document' => __($e->translationKey)]);
        }

        return back()->with('status', __('documents.flash.deleted'));
    }

    private function parent(string $alias, string $ulid): HasDocuments&Model
    {
        $class = Relation::getMorphedModel($alias);
        abort_unless(is_string($class) && is_subclass_of($class, HasDocuments::class), 404);

        /** @var HasDocuments&Model $parent */
        $parent = $class::query()->where('ulid', $ulid)->firstOrFail();

        return $parent;
    }

    private function safeFilename(string $name): string
    {
        $clean = trim((string) preg_replace('/[\x00-\x1F\x7F\/\\\\"]+/u', '_', $name));

        return $clean !== '' ? $clean : 'document';
    }
}
