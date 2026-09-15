<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Audit\Enums\AuditEvent;
use App\Domain\Audit\Exceptions\AuditLogImmutable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\CompanyScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Append-only, hash-chained audit entry. Written exclusively by AuditLogger.
 *
 * Reads are tenant-scoped (fail closed). Rows of the platform chain have company_id = null and are
 * only visible to system code.
 *
 * @property int $id
 * @property string $ulid
 * @property int|null $company_id
 * @property string $chain_key
 * @property int $sequence
 * @property int|null $actor_user_id
 * @property string|null $actor_name
 * @property AuditEvent $event
 * @property string|null $subject_type
 * @property int|null $subject_id
 * @property array<string, mixed>|null $old_values
 * @property array<string, mixed>|null $new_values
 * @property array<string, mixed>|null $metadata
 * @property string|null $reason
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property CarbonImmutable $occurred_at
 * @property string $key_id
 * @property string $previous_hash
 * @property string $hash
 */
class AuditLog extends Model
{
    use HasPublicUlid;

    public $timestamps = false;

    protected $dateFormat = 'Y-m-d H:i:s.u';

    protected $guarded = ['*'];

    protected static function booted(): void
    {
        static::addGlobalScope(new CompanyScope);

        static::updating(static fn () => throw AuditLogImmutable::make());
        static::deleting(static fn () => throw AuditLogImmutable::make());
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => AuditEvent::class,
            'sequence' => 'integer',
            'old_values' => 'array',
            'new_values' => 'array',
            'metadata' => 'array',
            'occurred_at' => 'immutable_datetime',
        ];
    }

    public function subjectLabel(): ?string
    {
        if ($this->subject_type === null) {
            return null;
        }

        $key = 'audit.subjects.'.$this->subject_type;
        $label = __($key);

        return $label === $key ? $this->subject_type : $label;
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_user_id');
    }
}
