<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Integrations\DTOs\SanctionsMatch;
use App\Domain\Integrations\Enums\ScreeningOutcome;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One screening of a counterparty or vessel against a list, with the list's version and what it matched. A hit
 * is recorded and shown; it never blocks anything by itself. Clearing a hit is a person's decision, with their
 * reason, and it is kept — so "we checked, and this is why we went ahead" survives the people who decided it.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property string $subject_type
 * @property int $subject_id
 * @property string $screened_name
 * @property string $provider
 * @property string $list_version
 * @property ScreeningOutcome $outcome
 * @property int $match_count
 * @property array<int, array<string, string|null>>|null $matches
 * @property string|null $cleared_reason
 * @property int|null $cleared_by_user_id
 * @property CarbonImmutable|null $cleared_at
 * @property int|null $screened_by_user_id
 * @property CarbonImmutable $screened_at
 * @property-read Model|null $subject
 * @property-read User|null $clearedBy
 * @property-read User|null $screenedBy
 */
class SanctionsScreening extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'outcome' => ScreeningOutcome::class,
            'matches' => 'array',
            'match_count' => 'integer',
            'screened_at' => 'immutable_datetime',
            'cleared_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return list<SanctionsMatch>
     */
    public function matches(): array
    {
        $matches = [];
        foreach ($this->matches ?? [] as $row) {
            $matches[] = new SanctionsMatch(
                (string) ($row['name'] ?? ''), (string) ($row['list'] ?? ''), (string) ($row['reason'] ?? ''),
                isset($row['identifier']) ? (string) $row['identifier'] : null,
                isset($row['programme']) ? (string) $row['programme'] : null,
            );
        }

        return $matches;
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function screenedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'screened_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function clearedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cleared_by_user_id');
    }
}
