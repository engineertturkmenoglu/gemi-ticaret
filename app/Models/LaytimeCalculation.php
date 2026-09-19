<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Money\Services\TransactionRate;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\ReconciliationStage;
use App\Domain\Sof\Enums\PortSide;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A saved laytime calculation: the terms, facts and overrides it used and what it produced. Append-only.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $operation_id
 * @property PortSide $port_side
 * @property int|null $contract_id
 * @property string $engine_version
 * @property ReconciliationStage $stage
 * @property string $input_hash
 * @property string $fingerprint
 * @property CarbonImmutable $laytime_commenced_at
 * @property CarbonImmutable $ended_at
 * @property CarbonImmutable|null $laytime_expired_at
 * @property int $allowed_minutes
 * @property int $used_minutes
 * @property int $remaining_minutes
 * @property int $demurrage_minutes
 * @property int $despatch_minutes
 * @property string|null $demurrage_amount
 * @property string|null $despatch_amount
 * @property string|null $currency
 * @property string|null $exchange_rate
 * @property string|null $exchange_rate_to
 * @property string|null $exchange_rate_source
 * @property DataConfidence $confidence
 * @property array<string, mixed> $inputs
 * @property array<string, mixed> $result
 * @property int|null $calculated_by_user_id
 * @property CarbonImmutable|null $created_at
 * @property-read Operation $operation
 * @property-read Contract|null $contract
 * @property-read User|null $calculatedBy
 */
class LaytimeCalculation extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'port_side' => PortSide::class,
            'stage' => ReconciliationStage::class,
            'confidence' => DataConfidence::class,
            'laytime_commenced_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'laytime_expired_at' => 'immutable_datetime',
            'demurrage_amount' => 'decimal:4',
            'exchange_rate' => 'decimal:10',
            'despatch_amount' => 'decimal:4',
            'inputs' => 'array',
            'result' => 'array',
        ];
    }

    /**
     * The rate this calculation's money is valued at, when one was booked with it.
     */
    public function bookedRate(): ?ExchangeRate
    {
        return $this->exchange_rate !== null && $this->exchange_rate_to !== null && $this->currency !== null
            ? new ExchangeRate($this->currency, $this->exchange_rate_to, $this->exchange_rate,
                (string) ($this->exchange_rate_source ?? TransactionRate::STORED), $this->ended_at)
            : null;
    }

    public function demurrage(): ?Money
    {
        return $this->demurrage_amount !== null && $this->currency !== null ? Money::of($this->demurrage_amount, $this->currency) : null;
    }

    public function despatch(): ?Money
    {
        return $this->despatch_amount !== null && $this->currency !== null ? Money::of($this->despatch_amount, $this->currency) : null;
    }

    /**
     * @return BelongsTo<Operation, $this>
     */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class);
    }

    /**
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function calculatedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'calculated_by_user_id');
    }
}
