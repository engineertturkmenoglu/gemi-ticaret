<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Cargo\Enums\CargoType;
use App\Domain\Cargo\Enums\PrimaryMeasure;
use App\Domain\Document\Contracts\HasDocuments;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Operation\Enums\OperationStatus;
use App\Domain\Reconciliation\Contracts\ReconciliationSubject;
use App\Domain\Sof\Enums\PortSide;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/**
 * A vessel operation: one commodity carried from a load port to a discharge port.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property string $reference
 * @property string|null $title
 * @property OperationStatus $status
 * @property CarbonImmutable $status_changed_at
 * @property int $commodity_id
 * @property int|null $vessel_id
 * @property int $load_port_id
 * @property int $discharge_port_id
 * @property int|null $supplier_id
 * @property int|null $buyer_id
 * @property int|null $agent_id
 * @property string|null $bl_quantity_base
 * @property string|null $bl_quantity_original
 * @property string|null $bl_quantity_unit
 * @property CarbonImmutable|null $bl_date
 * @property CarbonImmutable|null $laycan_start
 * @property CarbonImmutable|null $laycan_end
 * @property CarbonImmutable|null $eta_discharge
 * @property string|null $cancellation_reason
 * @property string|null $notes
 * @property-read Commodity $commodity
 * @property-read Vessel|null $vessel
 * @property-read Collection<int, OperationVessel> $operationVessels
 * @property-read Port $loadPort
 * @property-read Port $dischargePort
 * @property-read Counterparty|null $supplier
 * @property-read Counterparty|null $buyer
 * @property-read Counterparty|null $agent
 * @property-read Collection<int, OperationStatusChange> $statusChanges
 * @property-read Collection<int, Contract> $contracts
 * @property-read Collection<int, SofEvent> $sofEvents
 * @property-read Collection<int, TransportLeg> $transportLegs
 * @property-read Collection<int, Document> $documents
 */
class Operation extends Model implements HasDocuments, ReconciliationSubject
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['id', 'ulid', 'company_id', 'reference', 'status', 'status_changed_at'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OperationStatus::class,
            'status_changed_at' => 'immutable_datetime',
            'bl_quantity_base' => 'decimal:3',
            'bl_quantity_original' => 'decimal:6',
            'bl_date' => 'immutable_date',
            'laycan_start' => 'immutable_date',
            'laycan_end' => 'immutable_date',
            'eta_discharge' => 'immutable_datetime',
        ];
    }

    public function blQuantity(): ?Quantity
    {
        return $this->bl_quantity_base !== null
            ? Quantity::fromStorage($this->bl_quantity_base, $this->loadMissing('commodity')->commodity->primary_measure->dimension())
            : null;
    }

    public function reconciliationCargoType(): CargoType
    {
        return $this->loadMissing('commodity')->commodity->cargo_type;
    }

    public function reconciliationPrimaryMeasure(): PrimaryMeasure
    {
        return $this->loadMissing('commodity')->commodity->primary_measure;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('status', [OperationStatus::Closed->value, OperationStatus::Cancelled->value]);
    }

    /**
     * @return BelongsTo<Commodity, $this>
     */
    public function commodity(): BelongsTo
    {
        return $this->belongsTo(Commodity::class);
    }

    /**
     * @return BelongsTo<Vessel, $this>
     */
    public function vessel(): BelongsTo
    {
        return $this->belongsTo(Vessel::class);
    }

    /**
     * The vessels on this operation, lead first. Authoritative: `vessel_id` is derived from it.
     *
     * @return HasMany<OperationVessel, $this>
     */
    public function operationVessels(): HasMany
    {
        return $this->hasMany(OperationVessel::class)->orderBy('sequence');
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
     * @return BelongsTo<Counterparty, $this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class, 'supplier_id');
    }

    /**
     * @return BelongsTo<Counterparty, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class, 'buyer_id');
    }

    /**
     * @return BelongsTo<Counterparty, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class, 'agent_id');
    }

    /**
     * @return BelongsToMany<Contract, $this>
     */
    public function contracts(): BelongsToMany
    {
        return $this->belongsToMany(Contract::class)->withPivot('created_at');
    }

    /**
     * @return HasMany<SofEvent, $this>
     */
    public function sofEvents(): HasMany
    {
        return $this->hasMany(SofEvent::class);
    }

    /**
     * @return HasMany<TransportLeg, $this>
     */
    public function transportLegs(): HasMany
    {
        return $this->hasMany(TransportLeg::class);
    }

    /**
     * @return HasMany<DischargeReport, $this>
     */
    public function dischargeReports(): HasMany
    {
        return $this->hasMany(DischargeReport::class);
    }

    /**
     * @return HasMany<MeasurementEvent, $this>
     */
    public function measurements(): HasMany
    {
        return $this->hasMany(MeasurementEvent::class);
    }

    public function portFor(PortSide $side): Port
    {
        return $side === PortSide::Load
            ? $this->loadMissing('loadPort')->loadPort
            : $this->loadMissing('dischargePort')->dischargePort;
    }

    /**
     * @return MorphMany<Document, $this>
     */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable');
    }

    /**
     * @return HasMany<OperationStatusChange, $this>
     */
    public function statusChanges(): HasMany
    {
        return $this->hasMany(OperationStatusChange::class);
    }
}
