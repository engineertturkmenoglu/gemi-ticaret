<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Identity\Enums\SystemRole;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role as SpatieRole;

/**
 * System roles: company_id NULL, is_system true, name = SystemRole value.
 * Custom roles: company_id = tenant, name = display name.
 *
 * Deliberately NO global tenant scope: Spatie builds one global permission cache from
 * Permission::with('roles'); a tenant scope there would poison the cache with one tenant's view.
 * Application reads go through visibleToTenant() and tenant-aware route binding instead (ADR-019).
 *
 * @property int $id
 * @property string $ulid
 * @property int|null $company_id
 * @property string $name
 * @property string $guard_name
 * @property bool $is_system
 * @property string|null $description
 */
class Role extends SpatieRole
{
    use HasPublicUlid;

    /**
     * @var list<string>
     */
    protected $guarded = ['id', 'ulid', 'company_id', 'is_system'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['is_system' => 'boolean'];
    }

    /**
     * System roles plus the current tenant's custom roles. Fails closed without a tenant.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleToTenant(Builder $query): Builder
    {
        $companyId = app(TenantContext::class)->requireCompanyId(self::class);

        return $query->where(fn (Builder $q) => $q->whereNull('company_id')->orWhere('company_id', $companyId));
    }

    /**
     * Route model binding by ULID, restricted to roles the current tenant may see (404 otherwise).
     *
     * @param  mixed  $value
     * @param  string|null  $field
     */
    public function resolveRouteBinding($value, $field = null): ?Model
    {
        return static::query()->visibleToTenant()->where($field ?? $this->getRouteKeyName(), $value)->first();
    }

    public function systemRole(): ?SystemRole
    {
        return $this->is_system ? SystemRole::tryFrom($this->name) : null;
    }

    public function displayName(): string
    {
        return $this->systemRole()?->label() ?? $this->name;
    }

    public function displayDescription(): ?string
    {
        return $this->systemRole()?->description() ?? $this->description;
    }

    public function isEditableBy(Company $company): bool
    {
        return ! $this->is_system && $this->company_id === $company->id;
    }
}
