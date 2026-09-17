<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Enums\ProposalFieldStatus;
use App\Domain\Intelligence\Enums\ProposalStatus;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * What a model read out of a document, field by field, waiting for a person. Nothing here has touched the
 * record it is about: a proposal is applied only when someone accepts its fields, and the record then carries
 * confidence `ai_extracted` and a link back to this proposal.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property AiPurpose $purpose
 * @property ProposalStatus $status
 * @property string $subject_type
 * @property int $subject_id
 * @property int|null $document_id
 * @property string|null $source_name
 * @property string $prompt_version
 * @property int|null $ai_interaction_id
 * @property int|null $created_by_user_id
 * @property int|null $applied_by_user_id
 * @property CarbonImmutable|null $applied_at
 * @property CarbonImmutable|null $created_at
 * @property-read Collection<int, AiProposalField> $fields
 * @property-read Model|null $subject
 * @property-read Document|null $document
 * @property-read AiInteraction|null $interaction
 * @property-read User|null $author
 */
class AiProposal extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => AiPurpose::class,
            'status' => ProposalStatus::class,
            'applied_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function pendingCount(): int
    {
        return $this->fields->where('status', ProposalFieldStatus::Pending)->count();
    }

    public function acceptedCount(): int
    {
        return $this->fields->where('status', ProposalFieldStatus::Accepted)->count();
    }

    /**
     * @return HasMany<AiProposalField, $this>
     */
    public function fields(): HasMany
    {
        return $this->hasMany(AiProposalField::class, 'ai_proposal_id')->orderBy('id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return BelongsTo<AiInteraction, $this>
     */
    public function interaction(): BelongsTo
    {
        return $this->belongsTo(AiInteraction::class, 'ai_interaction_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
