<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Integrations\Enums\IntegrationOutcome;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\SharedOrTenantOwned;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One call to a third party: what was asked, what came back, how long it took and — when it failed — why.
 * Platform-wide work such as a public rate bulletin belongs to no company, so `company_id` may be null.
 *
 * @property int $id
 * @property string $ulid
 * @property int|null $company_id
 * @property int|null $user_id
 * @property string $integration
 * @property string $provider
 * @property string $operation
 * @property IntegrationOutcome $outcome
 * @property string|null $subject
 * @property int $items
 * @property int $latency_ms
 * @property string|null $error_key
 * @property string|null $error_detail
 * @property CarbonImmutable|null $created_at
 * @property-read User|null $user
 */
class IntegrationCall extends Model
{
    use HasPublicUlid, SharedOrTenantOwned;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'outcome' => IntegrationOutcome::class,
            'items' => 'integer',
            'latency_ms' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
