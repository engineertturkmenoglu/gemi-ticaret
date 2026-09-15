<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Laytime\Enums\LaytimeOverrideField;
use App\Domain\Sof\Enums\PortSide;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A manual change to a laytime input: who, when, why, old → new. Never edited; revoked with a reason.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $operation_id
 * @property PortSide $port_side
 * @property LaytimeOverrideField $field
 * @property int|null $sof_event_id
 * @property array<string, string|int|null>|null $old_value
 * @property array<string, string|int|null> $new_value
 * @property string $reason
 * @property int|null $created_by_user_id
 * @property CarbonImmutable|null $revoked_at
 * @property int|null $revoked_by_user_id
 * @property string|null $revoke_reason
 * @property CarbonImmutable|null $created_at
 * @property-read SofEvent|null $sofEvent
 * @property-read User|null $createdBy
 * @property-read User|null $revokedBy
 */
class LaytimeOverride extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'port_side' => PortSide::class,
            'field' => LaytimeOverrideField::class,
            'old_value' => 'array',
            'new_value' => 'array',
            'revoked_at' => 'immutable_datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('revoked_at');
    }

    /**
     * @return BelongsTo<SofEvent, $this>
     */
    public function sofEvent(): BelongsTo
    {
        return $this->belongsTo(SofEvent::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function revokedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'revoked_by_user_id');
    }
}
