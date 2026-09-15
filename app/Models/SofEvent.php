<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Sof\Enums\PortSide;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $operation_id
 * @property int $sof_event_type_id
 * @property PortSide $port_side
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable|null $ended_at
 * @property DataConfidence $confidence
 * @property int|null $source_document_id
 * @property string|null $remarks
 * @property int|null $recorded_by_user_id
 * @property CarbonImmutable|null $deleted_at
 * @property string|null $deletion_reason
 * @property-read SofEventType $type
 * @property-read Operation $operation
 * @property-read Document|null $sourceDocument
 * @property-read User|null $recordedBy
 * @property-read Collection<int, SofEventRevision> $revisions
 */
class SofEvent extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid, SoftDeletes;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'port_side' => PortSide::class,
            'occurred_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'confidence' => DataConfidence::class,
            'deleted_at' => 'immutable_datetime',
        ];
    }

    public function durationMinutes(): ?int
    {
        return $this->ended_at !== null ? (int) $this->occurred_at->diffInMinutes($this->ended_at) : null;
    }

    /**
     * @return BelongsTo<SofEventType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(SofEventType::class, 'sof_event_type_id');
    }

    /**
     * @return BelongsTo<Operation, $this>
     */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class);
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'source_document_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    /**
     * @return HasMany<SofEventRevision, $this>
     */
    public function revisions(): HasMany
    {
        return $this->hasMany(SofEventRevision::class);
    }
}
