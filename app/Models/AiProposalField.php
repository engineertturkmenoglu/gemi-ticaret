<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Intelligence\Enums\ProposalFieldStatus;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One proposed value with the quote it was read from, what the record said at the time, and what a person
 * decided. `accepted_value` is what was actually written — it can differ from the proposal, because editing a
 * value before confirming it is the normal case, not an exception.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $ai_proposal_id
 * @property string $path
 * @property ProposalFieldStatus $status
 * @property string|null $proposed_value
 * @property string|null $quote
 * @property string|null $current_value
 * @property string|null $accepted_value
 * @property string|null $rejection_reason
 * @property int|null $decided_by_user_id
 * @property CarbonImmutable|null $decided_at
 * @property-read AiProposal $proposal
 * @property-read User|null $decidedBy
 */
class AiProposalField extends Model
{
    use BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ProposalFieldStatus::class,
            'decided_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function isChange(): bool
    {
        return $this->current_value !== $this->proposed_value;
    }

    /**
     * @return BelongsTo<AiProposal, $this>
     */
    public function proposal(): BelongsTo
    {
        return $this->belongsTo(AiProposal::class, 'ai_proposal_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by_user_id');
    }
}
