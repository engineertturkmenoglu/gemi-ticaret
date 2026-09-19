<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Invoicing\Enums\InvoiceDirection;
use App\Domain\Invoicing\Enums\InvoiceStage;
use App\Domain\Invoicing\Enums\InvoiceStatus;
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

/**
 * An invoice of an operation: one we issue (receivable) or one we received (payable), provisional or final.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $operation_id
 * @property int|null $contract_id
 * @property int $counterparty_id
 * @property InvoiceDirection $direction
 * @property InvoiceStage $stage
 * @property InvoiceStatus $status
 * @property string $number
 * @property CarbonImmutable $issue_date
 * @property string|null $exchange_rate
 * @property string|null $exchange_rate_to
 * @property string|null $exchange_rate_source
 * @property CarbonImmutable|null $due_date
 * @property string $currency
 * @property string $subtotal
 * @property string|null $tax_amount
 * @property string $total
 * @property int|null $document_id
 * @property string|null $notes
 * @property string|null $status_reason
 * @property CarbonImmutable|null $status_changed_at
 * @property-read Operation $operation
 * @property-read Counterparty $counterparty
 * @property-read Contract|null $contract
 * @property-read Collection<int, InvoiceLine> $lines
 */
class Invoice extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'direction' => InvoiceDirection::class,
            'stage' => InvoiceStage::class,
            'status' => InvoiceStatus::class,
            'issue_date' => 'immutable_date',
            'exchange_rate' => 'decimal:10',
            'due_date' => 'immutable_date',
            'subtotal' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'total' => 'decimal:4',
            'status_changed_at' => 'immutable_datetime',
        ];
    }

    /**
     * The rate this invoice was booked at, when one was recorded with it.
     */
    public function bookedRate(): ?ExchangeRate
    {
        return $this->exchange_rate !== null && $this->exchange_rate_to !== null
            ? new ExchangeRate($this->currency, $this->exchange_rate_to, $this->exchange_rate,
                (string) ($this->exchange_rate_source ?? TransactionRate::STORED), $this->issue_date)
            : null;
    }

    public function money(): Money
    {
        return Money::of($this->total, $this->currency);
    }

    public function tax(): ?Money
    {
        return $this->tax_amount !== null ? Money::of($this->tax_amount, $this->currency) : null;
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
     * @return BelongsTo<Contract, $this>
     */
    public function contract(): BelongsTo
    {
        return $this->belongsTo(Contract::class);
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class)->orderBy('sort_order')->orderBy('id')->chaperone();
    }
}
