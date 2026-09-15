<?php

declare(strict_types=1);

namespace App\Domain\Document\Actions;

use App\Domain\Document\Exceptions\DocumentRejected;
use App\Models\Document;
use App\Models\ImportBatch;
use App\Models\MeasurementEvent;
use App\Models\PhotoEvidence;
use App\Models\SofEvent;

/**
 * Soft-deletes a document unless something recorded relies on it as evidence.
 */
final class DeleteDocument
{
    public function __invoke(Document $document): void
    {
        $inUse = PhotoEvidence::query()->where('document_id', $document->id)->exists()
            || MeasurementEvent::query()->where('source_document_id', $document->id)->exists()
            || SofEvent::query()->where('source_document_id', $document->id)->exists()
            || ImportBatch::query()->where('document_id', $document->id)->exists();

        if ($inUse) {
            throw new DocumentRejected('documents.errors.in_use_as_evidence');
        }

        $document->delete();
    }
}
