<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Integrations\Enums\InboundStatus;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An e-mail that arrived at this company's inbound address. The message is a record of what was sent, not of
 * what was believed: what it named and what we matched it to are kept apart, so a wrong match can be explained
 * and undone.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property string|null $provider_message_id
 * @property string $from_address
 * @property string|null $from_name
 * @property string|null $subject
 * @property InboundStatus $status
 * @property string|null $matched_reference
 * @property int|null $operation_id
 * @property int $attachment_count
 * @property string|null $note
 * @property int|null $handled_by_user_id
 * @property CarbonImmutable|null $handled_at
 * @property CarbonImmutable $received_at
 * @property-read Collection<int, InboundAttachment> $attachments
 * @property-read Operation|null $operation
 * @property-read User|null $handledBy
 */
class InboundMessage extends Model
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
            'attachment_count' => 'integer',
            'received_at' => 'immutable_datetime',
            'handled_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return HasMany<InboundAttachment, $this>
     */
    public function attachments(): HasMany
    {
        return $this->hasMany(InboundAttachment::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<Operation, $this>
     */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function handledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'handled_by_user_id');
    }
}
