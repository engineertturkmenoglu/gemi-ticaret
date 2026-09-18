<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Integrations\Enums\InboundStatus;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file that came with an inbound message. It waits on a holding disk — outside the document store — until it
 * is filed against a record or discarded, so nothing an unknown sender posted is a document until someone (or
 * an unambiguous reference in the message) says it is.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $inbound_message_id
 * @property string $filename
 * @property string $mime_type
 * @property int $size_bytes
 * @property string $sha256
 * @property string $storage_path
 * @property InboundStatus $status
 * @property int|null $document_id
 * @property string|null $rejected_reason
 * @property-read InboundMessage $message
 * @property-read Document|null $document
 */
class InboundAttachment extends Model
{
    use BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => InboundStatus::class,
            'size_bytes' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<InboundMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(InboundMessage::class, 'inbound_message_id');
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
