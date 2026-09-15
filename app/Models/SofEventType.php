<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Laytime\Enums\LaytimeEffect;
use App\Domain\Sof\Enums\SofCategory;
use App\Domain\Sof\Enums\SofMilestone;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\SharedOrTenantOwned;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * @property int $id
 * @property string $ulid
 * @property int|null $company_id
 * @property string $code
 * @property string|null $name
 * @property SofCategory $category
 * @property SofMilestone|null $milestone
 * @property bool $is_period
 * @property LaytimeEffect $laytime_effect
 * @property bool $is_active
 * @property int $sort_order
 */
class SofEventType extends Model
{
    use Auditable, HasPublicUlid, SharedOrTenantOwned;

    protected $guarded = ['id', 'ulid', 'company_id', 'milestone'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => SofCategory::class,
            'milestone' => SofMilestone::class,
            'is_period' => 'boolean',
            'laytime_effect' => LaytimeEffect::class,
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function label(): string
    {
        return $this->isGlobal() ? __('sof.types.'.$this->code) : (string) $this->name;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }
}
