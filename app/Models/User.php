<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Tenancy\Enums\CompanyStatus;
use App\Domain\Tenancy\Enums\MembershipStatus;
use App\Support\Database\HasPublicUlid;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Global identity. Tenant access is granted only through active memberships (ADR-004).
 *
 * @property int $id
 * @property string $ulid
 * @property string $name
 * @property string $email
 * @property string|null $locale
 * @property string|null $timezone
 * @property int|null $current_company_id
 */
#[Fillable(['name', 'email', 'password', 'locale', 'timezone'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, HasPublicUlid, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'immutable_datetime',
            'two_factor_confirmed_at' => 'immutable_datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Companies this user can currently act for (active membership in an active company).
     * Identity-side lookup filtered by user_id; safe outside tenant context.
     *
     * @return BelongsToMany<Company, $this>
     */
    public function accessibleCompanies(): BelongsToMany
    {
        return $this->belongsToMany(Company::class, 'company_memberships')
            ->wherePivot('status', MembershipStatus::Active->value)
            ->where('companies.status', CompanyStatus::Active->value);
    }

    public function canAccessCompany(Company $company): bool
    {
        return $this->accessibleCompanies()->whereKey($company->getKey())->exists();
    }
}
