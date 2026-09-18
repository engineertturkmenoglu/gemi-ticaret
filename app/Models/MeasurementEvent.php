<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Measurement\Enums\Dimension;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Enums\DataConfidence;
use App\Domain\Reconciliation\Enums\MeasurementMethod;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Domain\Sof\Enums\PortSide;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Every quantity observation, whatever the cargo type (SPEC §3.2).
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $operation_id
 * @property int|null $transport_leg_id
 * @property int|null $operation_vessel_id
 * @property PortSide|null $port_side
 * @property MeasurementPoint $point
 * @property MeasurementMethod $method
 * @property Dimension $dimension
 * @property string $quantity_base
 * @property string|null $gross_base
 * @property string|null $tare_base
 * @property string|null $damaged_base
 * @property string $original_value
 * @property string $original_unit
 * @property string|null $moisture_pct
 * @property DataConfidence $confidence
 * @property CarbonImmutable $measured_at
 * @property string|null $ticket_number
 * @property int|null $source_document_id
 * @property int|null $surveyor_id
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $notes
 * @property int|null $recorded_by_user_id
 * @property string|null $client_uuid
 * @property int|null $superseded_by_id
 * @property CarbonImmutable|null $superseded_at
 * @property string|null $supersede_reason
 * @property-read TransportLeg|null $leg
 * @property-read Operation $operation
 * @property-read OperationVessel|null $operationVessel
 * @property-read User|null $recordedBy
 * @property-read Counterparty|null $surveyor
 * @property-read Document|null $sourceDocument
 * @property-read Collection<int, PhotoEvidence> $photoEvidence
 */
class MeasurementEvent extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'point' => MeasurementPoint::class,
            'port_side' => PortSide::class,
            'method' => MeasurementMethod::class,
            'dimension' => Dimension::class,
            'confidence' => DataConfidence::class,
            'quantity_base' => 'decimal:3',
            'gross_base' => 'decimal:3',
            'tare_base' => 'decimal:3',
            'damaged_base' => 'decimal:3',
            'original_value' => 'decimal:6',
            'moisture_pct' => 'decimal:4',
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'measured_at' => 'immutable_datetime',
            'superseded_at' => 'immutable_datetime',
        ];
    }

    public function quantity(): Quantity
    {
        return Quantity::fromStorage($this->quantity_base, $this->dimension);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCurrent(Builder $query): Builder
    {
        return $query->whereNull('superseded_at');
    }

    /**
     * @return BelongsTo<TransportLeg, $this>
     */
    public function leg(): BelongsTo
    {
        return $this->belongsTo(TransportLeg::class, 'transport_leg_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    /**
     * @return HasMany<PhotoEvidence, $this>
     */
    public function photoEvidence(): HasMany
    {
        return $this->hasMany(PhotoEvidence::class)->orderBy('id');
    }

    /**
     * @return BelongsTo<Counterparty, $this>
     */
    public function surveyor(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class, 'surveyor_id');
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function sourceDocument(): BelongsTo
    {
        return $this->belongsTo(Document::class, 'source_document_id');
    }

    /**
     * The vessel a vessel-level figure belongs to; null on a truck weighing, which carries its ship
     * through its leg.
     *
     * @return BelongsTo<OperationVessel, $this>
     */
    public function operationVessel(): BelongsTo
    {
        return $this->belongsTo(OperationVessel::class);
    }

    /**
     * @return BelongsTo<Operation, $this>
     */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class);
    }
}
