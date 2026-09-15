<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Vessel\Enums\VesselType;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property string|null $imo_number
 * @property string $name
 * @property VesselType $vessel_type
 * @property string|null $flag_country_code
 * @property string|null $mmsi
 * @property string|null $call_sign
 * @property int|null $year_built
 * @property string|null $deadweight_kg
 * @property int|null $gross_tonnage
 * @property string|null $notes
 * @property string|null $particulars_source
 * @property CarbonImmutable|null $particulars_fetched_at
 * @property CarbonImmutable|null $archived_at
 */
class Vessel extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['id', 'ulid', 'company_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'vessel_type' => VesselType::class,
            'year_built' => 'integer',
            'gross_tonnage' => 'integer',
            'deadweight_kg' => 'decimal:3',
            'particulars_fetched_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
        ];
    }

    public function deadweight(): ?Quantity
    {
        return $this->deadweight_kg !== null ? Quantity::fromStorage($this->deadweight_kg, Dimension::Mass) : null;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('imo_number', 'like', $like));
    }
}
