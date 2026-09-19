<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Finance\Enums\CostCategory;
use App\Domain\Finance\Enums\CostSource;
use App\Domain\Finance\Enums\CostStatus;
use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\Services\TransactionRate;
use App\Domain\Money\ValueObjects\ExchangeRate;
use App\Domain\Money\ValueObjects\Money;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * One cost (or credit) line of an operation, in its original currency, either entered by a person or derived from a
 * laytime calculation, a claim, a carrier tariff or an invoice.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $operation_id
 * @property CostCategory $category
 * @property CostStatus $status
 * @property CostSource $source
 * @property string|null $source_type
 * @property int|null $source_id
 * @property int|null $counterparty_id
 * @property int|null $contract_id
 * @property int|null $document_id
 * @property string $description
 * @property string $amount
 * @property string $currency
 * @property string|null $exchange_rate
 * @property string|null $exchange_rate_to
 * @property string|null $exchange_rate_source
 * @property Dimension|null $dimension
 * @property string|null $quantity_base
 * @property string|null $unit_rate
 * @property string|null $unit
 * @property CarbonImmutable $incurred_on
 * @property int|null $created_by_user_id
 * @property-read Operation $operation
 * @property-read Counterparty|null $counterparty
 * @property-read Model|null $sourceRecord
 */
class Cost extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'category' => CostCategory::class,
            'status' => CostStatus::class,
            'source' => CostSource::class,
            'dimension' => Dimension::class,
            'amount' => 'decimal:4',
            'exchange_rate' => 'decimal:10',
            'quantity_base' => 'decimal:3',
            'unit_rate' => 'decimal:4',
            'incurred_on' => 'immutable_date',
        ];
    }

    /**
     * The rate this was booked at, when one was recorded with it.
     */
    public function bookedRate(): ?ExchangeRate
    {
        return $this->exchange_rate !== null && $this->exchange_rate_to !== null
            ? new ExchangeRate($this->currency, $this->exchange_rate_to, $this->exchange_rate,
                (string) ($this->exchange_rate_source ?? TransactionRate::STORED), $this->bookedRateDate())
            : null;
    }

    private function bookedRateDate(): CarbonImmutable
    {
        return $this->incurred_on;
    }

    public function money(): Money
    {
        return Money::of($this->amount, $this->currency);
    }

    /**
     * Signed contribution to the operation's result: credits reduce cost.
     */
    public function signedAmount(): Money
    {
        return $this->category->isCredit() ? $this->money()->negated() : $this->money();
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
     * @return BelongsTo<Counterparty, $this>
     */
    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function sourceRecord(): MorphTo
    {
        return $this->morphTo(__FUNCTION__, 'source_type', 'source_id');
    }
}
