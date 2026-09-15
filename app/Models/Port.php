<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\SharedOrTenantOwned;
use DateTimeZone;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $ulid
 * @property int|null $company_id
 * @property string|null $unlocode
 * @property string $name
 * @property string $country_code
 * @property string $timezone
 * @property string|null $latitude
 * @property string|null $longitude
 * @property bool $is_active
 */
#[Fillable(['unlocode', 'name', 'country_code', 'timezone', 'latitude', 'longitude', 'is_active'])]
class Port extends Model
{
    use Auditable, HasPublicUlid, SharedOrTenantOwned;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
        ];
    }

    public function zone(): DateTimeZone
    {
        return new DateTimeZone($this->timezone);
    }

    public function label(): string
    {
        return $this->unlocode !== null ? "{$this->name} ({$this->unlocode})" : $this->name;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(fn (Builder $q) => $q->where('name', 'like', $like)->orWhere('unlocode', 'like', strtoupper($like)));
    }
}
