<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Database\Factories\CounterpartyFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A business partner the company deals with. Never requires a user account.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property string $name
 * @property string|null $legal_name
 * @property string|null $country_code
 * @property string|null $tax_number
 * @property string|null $registration_number
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $website
 * @property string|null $address
 * @property string|null $notes
 * @property CarbonImmutable|null $archived_at
 * @property-read Collection<int, CounterpartyTypeAssignment> $typeAssignments
 * @property-read Collection<int, CounterpartyContact> $contacts
 */
#[Fillable(['name', 'legal_name', 'country_code', 'tax_number', 'registration_number', 'email', 'phone', 'website', 'address', 'notes'])]
class Counterparty extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    /** @use HasFactory<CounterpartyFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['archived_at' => 'immutable_datetime'];
    }

    /**
     * @return HasMany<CounterpartyTypeAssignment, $this>
     */
    public function typeAssignments(): HasMany
    {
        return $this->hasMany(CounterpartyTypeAssignment::class);
    }

    /**
     * @return HasMany<CounterpartyContact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(CounterpartyContact::class);
    }

    /**
     * @return list<CounterpartyType>
     */
    public function types(): array
    {
        $types = [];
        foreach ($this->typeAssignments as $assignment) {
            $types[] = $assignment->type;
        }

        return $types;
    }

    public function isArchived(): bool
    {
        return $this->archived_at !== null;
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
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOfType(Builder $query, CounterpartyType $type): Builder
    {
        return $query->whereHas('typeAssignments', fn (Builder $q) => $q->where('type', $type->value));
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%'.addcslashes($term, '%_\\').'%';

        return $query->where(fn (Builder $q) => $q
            ->where('name', 'like', $like)
            ->orWhere('legal_name', 'like', $like)
            ->orWhere('tax_number', 'like', $like));
    }
}
