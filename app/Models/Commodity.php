<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Cargo\Enums\CargoType;
use App\Domain\Cargo\Enums\PrimaryMeasure;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Reconciliation\Enums\ReconciliationStrategyKey;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\SharedOrTenantOwned;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\AsEnumCollection;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Commodity-agnostic cargo definition (SPEC §3.1).
 *
 * @property int $id
 * @property string $ulid
 * @property int|null $company_id
 * @property string $name
 * @property string|null $hs_code
 * @property CargoType $cargo_type
 * @property PrimaryMeasure $primary_measure
 * @property \Illuminate\Support\Collection<int, PrimaryMeasure> $secondary_measures
 * @property bool $quality_tracked
 * @property bool $moisture_governed
 * @property UnitOfMeasure $default_unit
 * @property string|null $notes
 * @property CarbonImmutable|null $archived_at
 * @property-read Collection<int, ToleranceProfile> $toleranceProfiles
 */
class Commodity extends Model
{
    use Auditable, HasPublicUlid, SharedOrTenantOwned;

    protected $guarded = ['id', 'ulid', 'company_id'];

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'cargo_type' => CargoType::class,
            'primary_measure' => PrimaryMeasure::class,
            'secondary_measures' => AsEnumCollection::of(PrimaryMeasure::class),
            'quality_tracked' => 'boolean',
            'moisture_governed' => 'boolean',
            'default_unit' => UnitOfMeasure::class,
            'archived_at' => 'immutable_datetime',
        ];
    }

    public function reconciliationStrategy(): ReconciliationStrategyKey
    {
        return ReconciliationStrategyKey::for($this->cargo_type, $this->primary_measure);
    }

    /**
     * @return HasMany<ToleranceProfile, $this>
     */
    public function toleranceProfiles(): HasMany
    {
        return $this->hasMany(ToleranceProfile::class);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('archived_at');
    }

    /**
     * Dimensions this cargo is measured in: the primary measure first, then secondary measures.
     *
     * @return list<Dimension>
     */
    public function measuredDimensions(): array
    {
        $dimensions = [$this->primary_measure->dimension()];
        foreach ($this->secondary_measures as $measure) {
            if (! in_array($measure->dimension(), $dimensions, true)) {
                $dimensions[] = $measure->dimension();
            }
        }

        return $dimensions;
    }
}
