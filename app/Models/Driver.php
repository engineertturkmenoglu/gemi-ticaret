<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A driver of a carrier. Never a user account. Holds personal data (KVKK/GDPR).
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int|null $carrier_id
 * @property string $full_name
 * @property string|null $phone
 * @property string|null $license_number
 * @property string|null $national_id_hash
 * @property string|null $national_id_last4
 * @property CarbonImmutable|null $anonymized_at
 * @property CarbonImmutable|null $archived_at
 * @property-read Counterparty|null $carrier
 */
class Driver extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    /**
     * @var list<string>
     */
    public const array PERSONAL_DATA = ['full_name', 'phone', 'license_number', 'national_id_hash', 'national_id_last4'];

    public const string ANONYMIZED_NAME = '[anonymized]';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'anonymized_at' => 'immutable_datetime',
            'archived_at' => 'immutable_datetime',
        ];
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }

    public function displayName(): string
    {
        return $this->isAnonymized() ? __('logistics.drivers.anonymized_name') : $this->full_name;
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
        return $query->whereNull('archived_at')->whereNull('anonymized_at');
    }
}
