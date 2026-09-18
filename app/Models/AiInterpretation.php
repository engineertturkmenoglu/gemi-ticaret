<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Intelligence\Enums\AiPurpose;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An answer written from a fixed set of deterministic facts. The facts are stored with it, so the reading can
 * always be checked against what the model was actually given, and the fingerprint ties it to that state: when
 * a figure changes, the explanation is out of date by construction rather than by judgement.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int|null $operation_id
 * @property int|null $case_file_id
 * @property AiPurpose $purpose
 * @property string $fact_fingerprint
 * @property string $locale
 * @property string $prompt_version
 * @property string $facts
 * @property string $body
 * @property string|null $cited
 * @property int|null $ai_interaction_id
 * @property int|null $created_by_user_id
 * @property CarbonImmutable|null $created_at
 * @property-read Operation $operation
 * @property-read AiInteraction|null $interaction
 * @property-read User|null $author
 */
class AiInterpretation extends Model
{
    use BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => AiPurpose::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return list<string>
     */
    public function citedIds(): array
    {
        return $this->cited === null || $this->cited === '' ? [] : explode(',', $this->cited);
    }

    /**
     * @return BelongsTo<CaseFile, $this>
     */
    public function caseFile(): BelongsTo
    {
        return $this->belongsTo(CaseFile::class, 'case_file_id');
    }

    /**
     * @return BelongsTo<Operation, $this>
     */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class);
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
