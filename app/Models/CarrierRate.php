<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Finance\Enums\RateBasis;
use App\Domain\Money\ValueObjects\Money;
use App\Domain\Reconciliation\Enums\TransportMode;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An agreed carrier tariff: per tonne or per trip, optionally limited to a commodity, a route or a destination, valid
 * from a date. Used to expect inland transport costs and to check carrier invoices.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $carrier_id
 * @property TransportMode $mode
 * @property int|null $commodity_id
 * @property int|null $load_port_id
 * @property int|null $discharge_port_id
 * @property string|null $destination
 * @property RateBasis $basis
 * @property string $amount
 * @property string $currency
 * @property string|null $minimum_charge
 * @property CarbonImmutable $valid_from
 * @property CarbonImmutable|null $valid_to
 * @property string|null $notes
 * @property-read Counterparty $carrier
 * @property-read Commodity|null $commodity
 * @property-read Port|null $loadPort
 * @property-read Port|null $dischargePort
 */
class CarrierRate extends Model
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
            'basis' => RateBasis::class,
            'amount' => 'decimal:4',
            'minimum_charge' => 'decimal:4',
            'valid_from' => 'immutable_date',
            'valid_to' => 'immutable_date',
        ];
    }

    public function money(): Money
    {
        return Money::of($this->amount, $this->currency);
    }

    public function minimum(): ?Money
    {
        return $this->minimum_charge !== null ? Money::of($this->minimum_charge, $this->currency) : null;
    }

    /**
     * Higher = more specific; used to pick between overlapping tariffs.
     */
    public function specificity(): int
    {
        return ($this->commodity_id !== null ? 4 : 0) + ($this->discharge_port_id !== null ? 2 : 0) + ($this->load_port_id !== null ? 1 : 0) + ($this->destination !== null ? 8 : 0);
    }

    /**
     * @return BelongsTo<Counterparty, $this>
     */
    public function carrier(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class, 'carrier_id');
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
}
