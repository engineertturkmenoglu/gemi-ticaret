<?php

declare(strict_types=1);

namespace App\Http\Controllers\Documents;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Services\AuditLogger;
use App\Domain\Laytime\Services\LaytimeWorkbench;
use App\Domain\Reporting\Documents\ClaimPack;
use App\Domain\Reporting\Documents\VoyageCloseOut;
use App\Domain\Sof\Enums\PortSide;
use App\Http\Controllers\Controller;
use App\Models\CaseFile;
use App\Models\Document;
use App\Models\LaytimeCalculation;
use App\Models\Operation;
use App\Models\User;
use App\Support\Pdf\PdfRenderer;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use ZipArchive;

/**
 * Documents produced on request from the records — never stored, so each one shows the figures as they stand when it
 * is asked for. A generated document is a reading, like a CSV export, and is not audited; the stored originals that
 * travel inside a claim pack are, exactly as a single download of each would be.
 */
final class GeneratedDocumentController extends Controller
{
    public function closeOut(Request $request, Operation $operation, VoyageCloseOut $report, PdfRenderer $pdf): Response
    {
        Gate::authorize('exportCloseOut', $operation);

        $bytes = $pdf->render('pdf.close-out', $report->for($operation, $this->reader($request)), __('documents.pdf.close_out.title'), $operation->reference);

        return $pdf->download($bytes, $operation->reference.' '.__('documents.pdf.close_out.file'));
    }

    public function laytimeStatement(Operation $operation, LaytimeWorkbench $workbench, PdfRenderer $pdf): Response|RedirectResponse
    {
        Gate::authorize('exportStatement', [LaytimeCalculation::class, $operation]);

        $side = PortSide::Discharge;
        ['loaded' => $loaded, 'result' => $result] = $workbench->for($operation, $side);
        if ($loaded === null || $result === null) {
            return back()->withErrors(['laytime' => __('laytime.errors.not_possible')]);
        }

        $operation->loadMissing(['vessel', 'commodity', 'loadPort', 'dischargePort']);
        (new EloquentCollection($loaded->overrides))->load(['createdBy:id,name', 'sofEvent.type']);
        $loaded->contract->loadMissing('counterparty');

        $bytes = $pdf->render('pdf.laytime-statement', [
            'operation' => $operation,
            'loaded' => $loaded,
            'result' => $result,
            'side' => $side,
            'port' => $operation->portFor($side),
        ], __('documents.pdf.statement.title'), $operation->reference.' · '.$loaded->contract->reference);

        return $pdf->download($bytes, $operation->reference.' '.__('documents.pdf.statement.file'));
    }

    public function claimPack(Request $request, CaseFile $case, ClaimPack $pack, PdfRenderer $pdf): Response
    {
        Gate::authorize('exportPack', $case);

        return $pdf->download($this->cover($request, $case, $pack, $pdf), $case->reference.' '.__('documents.pdf.pack.file'));
    }

    /**
     * The cover and every stored document the reader may open, in one archive. Each original is checked against the
     * fingerprint taken at upload before it leaves, and each leaving is audited as its own download would be.
     */
    public function claimPackArchive(Request $request, CaseFile $case, ClaimPack $pack, PdfRenderer $pdf, AuditLogger $audit): BinaryFileResponse|Response
    {
        Gate::authorize('exportPack', $case);

        $reader = $this->reader($request);
        $documents = $pack->documents($case, $reader);
        $disk = Storage::disk('documents');

        $contents = [];
        foreach ($documents as $document) {
            $bytes = $disk->exists($document->storage_path) ? (string) $disk->get($document->storage_path) : null;
            if ($bytes === null || hash('sha256', $bytes) !== $document->sha256) {
                Log::critical('Document integrity check failed', ['document' => $document->ulid, 'company' => $document->company_id]);
                $audit->record(AuditEvent::DocumentIntegrityFailed, $document, metadata: ['sha256' => $document->sha256]);

                return response(__('documents.errors.integrity'), Response::HTTP_CONFLICT);
            }
            $contents[] = [$document, $bytes];
        }

        $path = tempnam(sys_get_temp_dir(), 'claim-pack-');
        $zip = new ZipArchive;
        if ($path === false || $zip->open($path, ZipArchive::OVERWRITE) !== true) {
            abort(Response::HTTP_INTERNAL_SERVER_ERROR);
        }

        $zip->addFromString('00-'.PdfRenderer::filename($case->reference.' '.__('documents.pdf.pack.file')), $this->cover($request, $case, $pack, $pdf));
        foreach ($contents as $i => [$document, $bytes]) {
            /** @var Document $document */
            $extension = Str::lower(pathinfo($document->original_filename, PATHINFO_EXTENSION)) ?: 'bin';
            $zip->addFromString(sprintf('%02d-%s', $i + 1, PdfRenderer::filename($document->title, $extension)), $bytes);
            $audit->record(AuditEvent::DocumentDownloaded, $document, metadata: ['sha256' => $document->sha256, 'via' => 'claim_pack', 'case' => $case->ulid]);
        }
        $zip->close();

        return response()->download($path, PdfRenderer::filename($case->reference.' '.__('documents.pdf.pack.file'), 'zip'), [
            'Content-Type' => 'application/zip',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ])->deleteFileAfterSend();
    }

    private function cover(Request $request, CaseFile $case, ClaimPack $pack, PdfRenderer $pdf): string
    {
        return $pdf->render('pdf.claim-pack', $pack->for($case, $this->reader($request)), __('documents.pdf.pack.title'), $case->reference);
    }

    private function reader(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
