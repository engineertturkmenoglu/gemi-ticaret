<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Logistics\Enums\AssetKind;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int|null $carrier_id
 * @property AssetKind $kind
 * @property string $identifier
 * @property string $display_identifier
 * @property string|null $capacity_kg
 * @property string|null $tare_kg
 * @property string|null $notes
 * @property CarbonImmutable|null $archived_at
 * @property-read Counterparty|null $carrier
 */
class TransportAsset extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['id', 'ulid', 'company_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => AssetKind::class,
            'capacity_kg' => 'decimal:3',
            'tare_kg' => 'decimal:3',
            'archived_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Counterparty, $this>
     */
    public function carrier(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class, 'carrier_id');
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }
}
