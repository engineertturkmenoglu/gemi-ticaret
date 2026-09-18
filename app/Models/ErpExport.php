<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Integrations\Enums\ErpExportKind;
use App\Domain\Integrations\Enums\ErpExportStatus;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One batch that left for an accounting system: what was in it, the digest of exactly what was sent, and the
 * signature the receiver checks it with. The file is kept, so a dispute about what we sent is settled by
 * reading it rather than by rebuilding it from records that have moved on since.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property ErpExportKind $kind
 * @property CarbonImmutable $period_from
 * @property CarbonImmutable $period_to
 * @property ErpExportStatus $status
 * @property int $item_count
 * @property string $checksum
 * @property string $signature
 * @property string $storage_path
 * @property int $size_bytes
 * @property string|null $endpoint
 * @property int $delivery_attempts
 * @property CarbonImmutable|null $delivered_at
 * @property string|null $error_detail
 * @property int|null $created_by_user_id
 * @property-read User|null $createdBy
 */
class ErpExport extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => ErpExportKind::class,
            'status' => ErpExportStatus::class,
            'period_from' => 'immutable_date',
            'period_to' => 'immutable_date',
            'item_count' => 'integer',
            'size_bytes' => 'integer',
            'delivery_attempts' => 'integer',
            'delivered_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function shortChecksum(): string
    {
        return mb_substr($this->checksum, 0, 12);
    }

    /**
     * @return HasMany<ErpExportItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ErpExportItem::class, 'erp_export_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}
