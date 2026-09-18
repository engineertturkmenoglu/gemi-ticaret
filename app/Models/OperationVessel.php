<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Measurement\ValueObjects\Quantity;
use App\Domain\Reconciliation\Enums\MeasurementPoint;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One vessel on one operation — her parcel of the cargo. Her bill of lading, her draft survey and
 * her trucks hang off this row, which is what makes a ship → truck → destination chain per vessel
 * possible when three ships feed the same sale.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $operation_id
 * @property int $vessel_id
 * @property int $sequence
 * @property string|null $notes
 * @property int|null $created_by_user_id
 * @property CarbonImmutable|null $created_at
 * @property-read Operation $operation
 * @property-read Vessel $vessel
 * @property-read Collection<int, TransportLeg> $transportLegs
 * @property-read Collection<int, MeasurementEvent> $figures
 */
class OperationVessel extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sequence' => 'integer',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function name(): string
    {
        return $this->loadMissing('vessel')->vessel->name;
    }

    /**
     * Her own bill of lading quantity, when one has been recorded for this parcel.
     */
    public function blQuantity(): ?Quantity
    {
        $figure = $this->figures->first(fn (MeasurementEvent $event): bool => $event->superseded_at === null
            && $event->point === MeasurementPoint::Origin);

        return $figure?->quantity();
    }

    /**
     * @return BelongsTo<Operation, $this>
     */
    public function operation(): BelongsTo
    {
        return $this->belongsTo(Operation::class);
    }

    /**
     * @return BelongsTo<Vessel, $this>
     */
    public function vessel(): BelongsTo
    {
        return $this->belongsTo(Vessel::class);
    }

    /**
     * @return HasMany<TransportLeg, $this>
     */
    public function transportLegs(): HasMany
    {
        return $this->hasMany(TransportLeg::class);
    }

    /**
     * @return HasMany<MeasurementEvent, $this>
     */
    public function figures(): HasMany
    {
        return $this->hasMany(MeasurementEvent::class)->whereNull('transport_leg_id');
    }
}
