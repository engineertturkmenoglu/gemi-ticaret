<?php

declare(strict_types=1);

namespace App\Domain\Integrations\Actions;

use App\Domain\Document\Actions\StoreDocument;
use App\Domain\Document\Enums\DocumentType;
use App\Domain\Document\Exceptions\DocumentRejected;
use App\Domain\Integrations\Enums\InboundStatus;
use App\Domain\Integrations\Enums\IntegrationOutcome;
use App\Domain\Integrations\Services\IntegrationLog;
use App\Models\Company;
use App\Models\InboundAttachment;
use App\Models\InboundMessage;
use App\Models\Operation;
use App\Support\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Filesystem\Factory as Filesystems;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Takes an e-mail a provider parsed for us and turns it into a message with its attachments held aside. When
 * the message names exactly one of this company's operations, the attachments are filed against it; anything
 * else waits for a person (ADR-061).
 *
 * Nothing about the sender is trusted: the attachments are sniffed and size-checked like any upload, and the
 * address only decides which company the message belongs to.
 */
final readonly class ReceiveInboundMail
{
    public const string INTEGRATION = 'inbound_mail';

    /** `OP-2026-0001` and anything else shaped like a reference this company issues. */
    private const string REFERENCE_PATTERN = '/\b([A-Z]{2,5}-\d{4}-\d{3,5})\b/i';

    public function __construct(
        private StoreDocument $store,
        private IntegrationLog $log,
        private TenantContext $tenant,
        private Filesystems $filesystems,
        private ConnectionInterface $db,
    ) {}

    /**
     * @param  list<UploadedFile>  $attachments
     */
    public function __invoke(
        Company $company,
        string $from,
        ?string $fromName,
        ?string $subject,
        ?string $body,
        array $attachments,
        ?string $providerMessageId = null,
        ?CarbonImmutable $receivedAt = null,
    ): InboundMessage {
        return $this->tenant->runForCompany($company, function () use ($company, $from, $fromName, $subject, $body, $attachments, $providerMessageId, $receivedAt): InboundMessage {
            $existing = $providerMessageId !== null
                ? InboundMessage::query()->where('provider_message_id', $providerMessageId)->first()
                : null;
            if ($existing !== null) {
                // A provider retrying is not a second e-mail.
                return $existing->loadMissing(['attachments', 'operation']);
            }

            [$reference, $operation] = $this->match($subject, $body);

            $message = $this->db->transaction(function () use ($company, $from, $fromName, $subject, $attachments, $providerMessageId, $receivedAt, $reference, $operation): InboundMessage {
                $message = new InboundMessage;
                $message->forceFill([
                    'company_id' => $company->id,
                    'provider_message_id' => $providerMessageId !== null ? mb_substr($providerMessageId, 0, 190) : null,
                    'from_address' => mb_substr($from, 0, 255),
                    'from_name' => $fromName !== null ? mb_substr($fromName, 0, 190) : null,
                    'subject' => $subject !== null ? mb_substr($subject, 0, 255) : null,
                    'status' => InboundStatus::Pending,
                    'matched_reference' => $reference,
                    'operation_id' => $operation?->id,
                    'attachment_count' => count($attachments),
                    'received_at' => $receivedAt ?? CarbonImmutable::now('UTC'),
                ])->save();

                foreach ($attachments as $file) {
                    $this->hold($message, $file);
                }

                return $message->load('attachments');
            });

            // An unambiguous reference files itself; everything else waits for a person.
            if ($operation !== null) {
                $this->fileAll($message, $operation);
            }

            $this->log->record(self::INTEGRATION, 'mail', 'receive',
                $operation !== null ? IntegrationOutcome::Succeeded : IntegrationOutcome::Empty,
                $subject !== null ? mb_substr($subject, 0, 120) : $from,
                items: count($attachments));

            // The operation is loaded here, inside the tenant context, so callers can read it outside one.
            return $message->fresh(['attachments', 'operation']) ?? $message;
        });
    }

    /**
     * Files every held attachment of a message against a record, as documents.
     */
    public function fileAll(InboundMessage $message, Operation $operation): InboundMessage
    {
        foreach ($message->loadMissing('attachments')->attachments as $attachment) {
            if ($attachment->status->isOpen()) {
                $this->file($attachment, $operation);
            }
        }

        $filed = $message->attachments()->where('status', InboundStatus::Filed)->count();
        $message->forceFill([
            'status' => $filed > 0 ? InboundStatus::Filed : $message->status,
            'operation_id' => $operation->id,
        ])->save();

        return $message;
    }

    /**
     * One held file becomes a document, or is marked with the reason it cannot be.
     */
    public function file(InboundAttachment $attachment, Operation $operation, DocumentType $type = DocumentType::Other): InboundAttachment
    {
        $disk = $this->filesystems->disk('inbound');
        $path = $disk->path($attachment->storage_path);

        try {
            $document = ($this->store)(null, $operation, new UploadedFile($path, $attachment->filename, $attachment->mime_type, test: true),
                $type, notes: __('integrations.inbound.note', ['from' => $attachment->loadMissing('message')->message->from_address]));
        } catch (DocumentRejected $rejected) {
            $attachment->forceFill([
                'status' => InboundStatus::Discarded,
                'rejected_reason' => mb_substr($rejected->getMessage(), 0, 120),
            ])->save();

            return $attachment;
        }

        $attachment->forceFill(['status' => InboundStatus::Filed, 'document_id' => $document->id, 'rejected_reason' => null])->save();
        $disk->delete($attachment->storage_path);

        return $attachment;
    }

    /**
     * @return array{0: string|null, 1: Operation|null}
     */
    private function match(?string $subject, ?string $body): array
    {
        preg_match_all(self::REFERENCE_PATTERN, ($subject ?? '').' '.($body ?? ''), $found);
        $references = array_values(array_unique(array_map(fn (string $r) => mb_strtoupper($r), $found[1])));
        if ($references === []) {
            return [null, null];
        }

        $operations = Operation::query()->whereIn('reference', $references)->get();

        // Exactly one operation, named once: anything else is ambiguous and belongs to a person.
        return count($references) === 1 && $operations->count() === 1
            ? [$references[0], $operations->first()]
            : [implode(', ', array_slice($references, 0, 3)), null];
    }

    private function hold(InboundMessage $message, UploadedFile $file): InboundAttachment
    {
        $disk = $this->filesystems->disk('inbound');
        $ulid = Str::lower((string) Str::ulid());
        $path = $disk->putFileAs($message->company_id.'/'.$ulid, $file, $ulid.'.bin');

        $attachment = new InboundAttachment;
        $attachment->forceFill([
            'company_id' => $message->company_id,
            'inbound_message_id' => $message->id,
            'filename' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => mb_substr((string) (new \finfo(FILEINFO_MIME_TYPE))->file((string) $file->getRealPath()), 0, 120),
            'size_bytes' => (int) $file->getSize(),
            'sha256' => (string) hash_file('sha256', (string) $file->getRealPath()),
            'storage_path' => is_string($path) ? $path : '',
            'status' => InboundStatus::Pending,
        ])->save();

        return $attachment;
    }
}
