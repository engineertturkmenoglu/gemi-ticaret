<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person at a counterparty. Holds personal data (KVKK/GDPR): audited without values, erasable.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $counterparty_id
 * @property string $name
 * @property string|null $position
 * @property string|null $email
 * @property string|null $phone
 * @property bool $is_primary
 * @property CarbonImmutable|null $anonymized_at
 */
#[Fillable(['name', 'position', 'email', 'phone', 'is_primary'])]
class CounterpartyContact extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    /**
     * Attributes that are personal data; the audit trail records that they changed, not their values.
     *
     * @var list<string>
     */
    public const array PERSONAL_DATA = ['name', 'position', 'email', 'phone'];

    public const string ANONYMIZED_NAME = '[anonymized]';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
            'anonymized_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Counterparty, $this>
     */
    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class);
    }

    public function displayName(): string
    {
        return $this->isAnonymized() ? __('counterparties.contacts.anonymized_name') : $this->name;
    }

    public function isAnonymized(): bool
    {
        return $this->anonymized_at !== null;
    }
}
