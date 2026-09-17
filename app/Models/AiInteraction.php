<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Intelligence\Enums\AiPurpose;
use App\Domain\Intelligence\Enums\AiStatus;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One call to an AI provider: what it was for, which model and prompt version answered, what it cost and
 * how long it took — including the calls that failed. Prompts and answers are deliberately not stored
 * here; this is metering and an audit trail of use, not a transcript.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int|null $user_id
 * @property AiPurpose $purpose
 * @property AiStatus $status
 * @property string $provider
 * @property string $model
 * @property string $prompt_version
 * @property string|null $locale
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property int $input_tokens
 * @property int $output_tokens
 * @property string $cost_usd
 * @property int $latency_ms
 * @property string|null $error_key
 * @property string|null $error_detail
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 * @property-read Model|null $subject
 */
class AiInteraction extends Model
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
            'status' => AiStatus::class,
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'latency_ms' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function cost(): BigDecimal
    {
        return BigDecimal::of($this->cost_usd);
    }

    public function tokens(): int
    {
        return $this->input_tokens + $this->output_tokens;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSince(Builder $query, CarbonImmutable $from): Builder
    {
        return $query->where('created_at', '>=', $from);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
