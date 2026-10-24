<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Contract\Enums\CargoHandling;
use App\Domain\Contract\Enums\ContractStatus;
use App\Domain\Contract\Enums\ContractType;
use App\Domain\Contract\Enums\Incoterm;
use App\Domain\Contract\Enums\IncotermVariant;
use App\Domain\Contract\Enums\InlandLogistics;
use App\Domain\Contract\Enums\LaytimeBasis;
use App\Domain\Contract\Enums\PriceBasis;
use App\Domain\Document\Contracts\HasDocuments;
use App\Domain\Measurement\Enums\UnitOfMeasure;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Money\ValueObjects\Money;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property ContractType $contract_type
 * @property InlandLogistics|null $inland_logistics
 * @property IncotermVariant|null $incoterm_variant
 * @property CargoHandling|null $cargo_handling
 * @property string $reference
 * @property ContractStatus $status
 * @property int $counterparty_id
 * @property int|null $commodity_id
 * @property CarbonImmutable|null $contract_date
 * @property Incoterm|null $incoterm
 * @property int|null $load_port_id
 * @property int|null $discharge_port_id
 * @property CarbonImmutable|null $laycan_start
 * @property CarbonImmutable|null $laycan_end
 * @property string|null $quantity_base
 * @property string|null $quantity_original
 * @property string|null $quantity_unit
 * @property string|null $quantity_tolerance_pct
 * @property PriceBasis|null $price_basis
 * @property string|null $unit_price
 * @property string|null $price_currency
 * @property string|null $price_unit
 * @property string|null $price_formula
 * @property string|null $discharge_rate_base
 * @property string|null $discharge_rate_unit
 * @property LaytimeBasis|null $laytime_basis
 * @property int|null $notice_time_hours
 * @property string|null $laytime_allowed_hours
 * @property string|null $demurrage_rate_per_day
 * @property string|null $despatch_rate_per_day
 * @property string|null $demurrage_currency
 * @property int|null $claim_time_bar_days
 * @property string|null $notes
 * @property-read Counterparty $counterparty
 * @property-read Commodity|null $commodity
 * @property-read Port|null $loadPort
 * @property-read Port|null $dischargePort
 * @property-read Collection<int, Operation> $operations
 * @property-read Collection<int, Document> $documents
 */
class Contract extends Model implements HasDocuments
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['id', 'ulid', 'company_id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'contract_type' => ContractType::class,
            'status' => ContractStatus::class,
            'incoterm' => Incoterm::class,
            'inland_logistics' => InlandLogistics::class,
            'incoterm_variant' => IncotermVariant::class,
            'cargo_handling' => CargoHandling::class,
            'price_basis' => PriceBasis::class,
            'laytime_basis' => LaytimeBasis::class,
            'contract_date' => 'immutable_date',
            'laycan_start' => 'immutable_date',
            'laycan_end' => 'immutable_date',
            'quantity_base' => 'decimal:3',
            'quantity_original' => 'decimal:6',
            'quantity_tolerance_pct' => 'decimal:4',
            'unit_price' => 'decimal:4',
            'discharge_rate_base' => 'decimal:3',
            'laytime_allowed_hours' => 'decimal:2',
            'demurrage_rate_per_day' => 'decimal:4',
            'despatch_rate_per_day' => 'decimal:4',
            'notice_time_hours' => 'integer',
            'claim_time_bar_days' => 'integer',
        ];
    }

    /**
     * Who trucks the cargo inland under this contract: what it states, otherwise what its Incoterm implies, and
     * — for a sale with neither — ourselves, as the product has always assumed. Null for anything but a sale.
     */
    public function effectiveInlandLogistics(): ?InlandLogistics
    {
        if ($this->contract_type !== ContractType::Sales) {
            return null;
        }

        return $this->inland_logistics
            ?? ($this->incoterm !== null && ! $this->incoterm->sellerCarriesInland() ? InlandLogistics::Buyer : InlandLogistics::Ours);
    }

    /**
     * Whether the effective value was stated on the contract rather than read from its Incoterm.
     */
    public function inlandLogisticsStated(): bool
    {
        return $this->inland_logistics !== null;
    }

    public function quantity(): ?Quantity
    {
        $unit = UnitOfMeasure::tryFrom((string) $this->quantity_unit);

        return $this->quantity_base !== null && $unit !== null ? Quantity::fromStorage($this->quantity_base, $unit->dimension()) : null;
    }

    public function unitPrice(): ?Money
    {
        return $this->unit_price !== null && $this->price_currency !== null ? Money::of($this->unit_price, $this->price_currency) : null;
    }

    public function demurrageRate(): ?Money
    {
        return $this->demurrage_rate_per_day !== null && $this->demurrage_currency !== null ? Money::of($this->demurrage_rate_per_day, $this->demurrage_currency) : null;
    }

    public function despatchRate(): ?Money
    {
        return $this->despatch_rate_per_day !== null && $this->demurrage_currency !== null ? Money::of($this->despatch_rate_per_day, $this->demurrage_currency) : null;
    }

    /**
     * @return BelongsTo<Counterparty, $this>
     */
    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class);
    }

    /**
     * @return BelongsTo<Commodity, $this>
     */
    public function commodity(): BelongsTo
    {
        return $this->belongsTo(Commodity::class);
    }

    /**
     * @return BelongsTo<Port, $this>
     */
    public function loadPort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'load_port_id');
    }

    /**
     * @return BelongsTo<Port, $this>
     */
    public function dischargePort(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'discharge_port_id');
    }

    /**
     * @return BelongsToMany<Operation, $this>
     */
    public function operations(): BelongsToMany
    {
        return $this->belongsToMany(Operation::class)->withPivot('created_at');
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }
}
