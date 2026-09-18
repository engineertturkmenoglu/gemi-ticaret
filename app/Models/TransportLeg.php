<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Logistics\Enums\LegStatus;
use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Domain\Reconciliation\Enums\TransportMode;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One movement of cargo (SPEC §3.4). A truck trip is a leg with mode = truck.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $operation_id
 * @property int|null $operation_vessel_id
 * @property int $sequence
 * @property TransportMode $mode
 * @property LegStatus $status
 * @property int|null $carrier_id
 * @property int|null $asset_id
 * @property int|null $trailer_asset_id
 * @property int|null $driver_id
 * @property string|null $vehicle_identifier
 * @property string|null $vehicle_display
 * @property string|null $trailer_identifier
 * @property string|null $waybill_number
 * @property string|null $destination
 * @property list<string>|null $seal_numbers
 * @property CarbonImmutable|null $departed_at
 * @property CarbonImmutable|null $arrived_at
 * @property string|null $notes
 * @property string|null $cancellation_reason
 * @property string|null $client_uuid
 * @property-read Operation $operation
 * @property-read OperationVessel|null $operationVessel
 * @property-read Counterparty|null $carrier
 * @property-read TransportAsset|null $asset
 * @property-read Driver|null $driver
 * @property-read Collection<int, MeasurementEvent> $measurements
 */
class TransportLeg extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => TransportMode::class,
            'status' => LegStatus::class,
            'seal_numbers' => 'array',
            'departed_at' => 'immutable_datetime',
            'arrived_at' => 'immutable_datetime',
            'sequence' => 'integer',
        ];
    }

    /**
     * Current (not superseded) measurement at a point, from the loaded relation.
     */
    public function measurementAt(MeasurementPoint $point): ?MeasurementEvent
    {
        return $this->measurements->first(fn (MeasurementEvent $m): bool => $m->point === $point && $m->superseded_at === null);
    }

    /**
     * Destination − load net quantity (negative = shortage), when both are measured.
     */
    public function variance(MeasurementPoint $from, MeasurementPoint $to): ?Quantity
    {
        $out = $this->measurementAt($from);
        $in = $this->measurementAt($to);

        return $out !== null && $in !== null && $out->dimension === $in->dimension
            ? Quantity::fromStorage($in->quantity_base, $in->dimension)->minus(Quantity::fromStorage($out->quantity_base, $out->dimension))
            : null;
    }

    /**
     * @return BelongsTo<Operation, $this>
     */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class);
    }

    /**
     * The vessel this truck was loaded from, as a parcel of the operation.
     *
     * @return BelongsTo<OperationVessel, $this>
     */
    public function operationVessel(): BelongsTo
    {
        return $this->belongsTo(OperationVessel::class);
    }

    /**
     * @return BelongsTo<Counterparty, $this>
     */
    public function carrier(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class, 'carrier_id');
    }

    /**
     * @return BelongsTo<TransportAsset, $this>
     */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(TransportAsset::class, 'asset_id');
    }

    /**
     * @return BelongsTo<Driver, $this>
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Driver::class);
    }

    /**
     * @return HasMany<MeasurementEvent, $this>
     */
    public function measurements(): HasMany
    {
        return $this->hasMany(MeasurementEvent::class);
    }
}
