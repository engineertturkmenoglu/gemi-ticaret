<?php

declare(strict_types=1);

namespace App\Domain\Document\Actions;

use App\Domain\Document\Contracts\HasDocuments;
use App\Domain\Document\Enums\DocumentType;
use App\Domain\Document\Exceptions\DocumentRejected;
use App\Models\Document;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Throwable;

final readonly class StoreDocument
{
    /**
     * Content types detected from the file bytes (not the client-supplied name or header).
     */
    public const array ALLOWED_MIME_TYPES = [
        'application/pdf',
        'image/jpeg',
        'image/png',
        'image/webp',
        'image/heic',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'text/csv',
        'text/plain',
    ];

    public const int MAX_BYTES = 25 * 1024 * 1024;

    public function __construct(
        private ConnectionInterface $db,
        private Filesystems $filesystems,
        private TenantContext $tenant,
    ) {}

    /**
     * @param  User|null  $actor  null when the file arrived by e-mail and nobody in this company uploaded it
     */
    public function __invoke(?User $actor, HasDocuments&Model $parent, UploadedFile $file, DocumentType $type, ?string $title = null, ?string $notes = null): Document
    {
        // Sniff the actual bytes; never trust the client name, header or extension-based guesses.
        $mime = (string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) $file->getRealPath());
        if (! in_array($mime, self::ALLOWED_MIME_TYPES, true)) {
            throw new DocumentRejected('documents.errors.type_not_allowed');
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_BYTES) {
            throw new DocumentRejected('documents.errors.size');
        }

        $sha256 = (string) hash_file('sha256', (string) $file->getRealPath());

        $duplicate = $parent->documents()->where('sha256', $sha256)->exists();
        if ($duplicate) {
            throw new DocumentRejected('documents.errors.duplicate');
        }

        $company = $this->tenant->requireCompany();
        $ulid = Str::lower((string) Str::ulid());
        $directory = $company->ulid.'/'.now()->format('Y/m');
        $disk = $this->filesystems->disk('documents');

        $path = $disk->putFileAs($directory, $file, $ulid.'.bin');
        if (! is_string($path)) {
            throw new DocumentRejected('documents.errors.storage');
        }

        try {
            return $this->db->transaction(function () use ($actor, $parent, $file, $type, $title, $notes, $mime, $size, $sha256, $ulid, $path): Document {
                $document = new Document;
                $document->forceFill([
                    'ulid' => $ulid,
                    'documentable_type' => $parent->getMorphClass(),
                    'documentable_id' => $parent->getKey(),
                    'document_type' => $type,
                    'title' => $title !== null && trim($title) !== '' ? trim($title) : Str::limit($file->getClientOriginalName(), 200, ''),
                    'original_filename' => Str::limit($file->getClientOriginalName(), 255, ''),
                    'storage_path' => $path,
                    'mime_type' => $mime,
                    'size_bytes' => $size,
                    'sha256' => $sha256,
                    'uploaded_by_user_id' => $actor?->id,
                    'notes' => $notes,
                ])->save();

                return $document;
            });
        } catch (Throwable $e) {
            // Never leave an orphaned file without its record.
            $disk->delete($path);

            throw $e;
        }
    }
}
