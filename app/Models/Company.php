<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use Database\Factories\CompanyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The tenant. Global (not itself tenant-scoped); access is always via membership.
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string $slug
 * @property string|null $inbound_token
 * @property string|null $country_code
 * @property CompanyStatus $status
 * @property string $default_locale
 * @property string $default_timezone
 * @property string $reporting_currency
 * @property UnitOfMeasure $mass_unit
 * @property UnitOfMeasure $volume_unit
 */
#[Fillable(['name', 'slug', 'country_code', 'default_locale', 'default_timezone', 'reporting_currency', 'mass_unit', 'volume_unit'])]
class Company extends Model
{
    /** @use HasFactory<CompanyFactory> */
    use Auditable, HasFactory, HasPublicUlid;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CompanyStatus::class,
            'mass_unit' => UnitOfMeasure::class,
            'volume_unit' => UnitOfMeasure::class,
        ];
    }

    public function isActive(): bool
    {
        return $this->status === CompanyStatus::Active;
    }

    /**
     * Memberships, read from the company side. Tenant-scoped model: use inside tenant context.
     *
     * @return HasMany<CompanyMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(CompanyMembership::class);
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function activeUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_memberships')
            ->wherePivot('status', MembershipStatus::Active->value);
    }
}
