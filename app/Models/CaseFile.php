<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Cases\Enums\CaseStatus;
use App\Domain\Cases\Enums\CaseType;
use App\Domain\Cases\Enums\ClaimDirection;
use App\Domain\Document\Contracts\HasDocuments;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\Services\TransactionRate;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Money\ValueObjects\Money;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A claim or recovery file (SPEC §4): what went wrong, against whom, with which evidence, and how much
 * was detected, claimed and actually recovered.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $operation_id
 * @property int|null $laytime_calculation_id
 * @property int|null $contract_id
 * @property string $reference
 * @property CaseType $type
 * @property ClaimDirection $direction
 * @property CaseStatus $status
 * @property string $title
 * @property string|null $description
 * @property int|null $counterparty_id
 * @property int|null $owner_user_id
 * @property string $currency
 * @property string|null $exchange_rate
 * @property string|null $exchange_rate_to
 * @property string|null $exchange_rate_source
 * @property string|null $amount_detected
 * @property string|null $amount_claimed
 * @property string|null $amount_agreed
 * @property CarbonImmutable|null $agreed_on
 * @property string $amount_recovered
 * @property Dimension|null $dimension
 * @property string|null $quantity_base
 * @property CarbonImmutable|null $time_bar_on
 * @property CarbonImmutable|null $submitted_at
 * @property CarbonImmutable|null $closed_at
 * @property int|null $created_by_user_id
 * @property CarbonImmutable|null $created_at
 * @property-read Operation $operation
 * @property-read Counterparty|null $counterparty
 * @property-read LaytimeCalculation|null $laytimeCalculation
 * @property-read Contract|null $contract
 * @property-read User|null $owner
 * @property-read Collection<int, CaseEvidence> $evidence
 * @property-read Collection<int, CaseNote> $notes
 * @property-read Collection<int, Document> $documents
 */
class CaseFile extends Model implements HasDocuments
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => CaseType::class,
            'direction' => ClaimDirection::class,
            'amount_agreed' => 'decimal:4',
            'exchange_rate' => 'decimal:10',
            'agreed_on' => 'immutable_date',
            'status' => CaseStatus::class,
            'dimension' => Dimension::class,
            'amount_detected' => 'decimal:4',
            'amount_claimed' => 'decimal:4',
            'amount_recovered' => 'decimal:4',
            'quantity_base' => 'decimal:3',
            'time_bar_on' => 'immutable_date',
            'submitted_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
        ];
    }

    /**
     * The rate this claim is valued at, when one was booked with it.
     */
    public function bookedRate(): ?ExchangeRate
    {
        return $this->exchange_rate !== null && $this->exchange_rate_to !== null
            ? new ExchangeRate($this->currency, $this->exchange_rate_to, $this->exchange_rate,
                (string) ($this->exchange_rate_source ?? TransactionRate::STORED),
                $this->agreed_on ?? $this->submitted_at ?? $this->created_at ?? CarbonImmutable::now('UTC'))
            : null;
    }

    public function detected(): ?Money
    {
        return $this->amount_detected !== null ? Money::of($this->amount_detected, $this->currency) : null;
    }

    public function claimed(): ?Money
    {
        return $this->amount_claimed !== null ? Money::of($this->amount_claimed, $this->currency) : null;
    }

    public function agreed(): ?Money
    {
        return $this->amount_agreed !== null ? Money::of($this->amount_agreed, $this->currency) : null;
    }

    public function recovered(): Money
    {
        return Money::of($this->amount_recovered, $this->currency);
    }

    public function quantity(): ?Quantity
    {
        return $this->quantity_base !== null && $this->dimension !== null ? Quantity::fromStorage($this->quantity_base, $this->dimension) : null;
    }

    /**
     * @return BelongsTo<Operation, $this>
     */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class);
    }

    /**
     * @return BelongsTo<LaytimeCalculation, $this>
     */
    public function laytimeCalculation(): BelongsTo
    {
        return $this->belongsTo(LaytimeCalculation::class);
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * @return BelongsTo<Counterparty, $this>
     */
    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /**
     * @return HasMany<CaseEvidence, $this>
     */
    public function evidence(): HasMany
    {
        return $this->hasMany(CaseEvidence::class);
    }

    /**
     * @return HasMany<CaseNote, $this>
     */
    public function notes(): HasMany
    {
        return $this->hasMany(CaseNote::class);
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
