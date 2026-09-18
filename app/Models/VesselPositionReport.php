<?php

declare(strict_types=1);

namespace App\Models;

use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A position a third party reported for one of our vessels. Kept as history rather than overwritten, so "where
 * did we think she was when we made that decision" stays answerable.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $vessel_id
 * @property float $latitude
 * @property float $longitude
 * @property float|null $speed_knots
 * @property float|null $course_degrees
 * @property string|null $destination
 * @property string|null $navigational_status
 * @property CarbonImmutable|null $eta
 * @property CarbonImmutable $reported_at
 * @property CarbonImmutable $fetched_at
 * @property string $provider
 * @property-read Vessel $vessel
 */
class VesselPositionReport extends Model
{
    use BelongsToCompany, HasPublicUlid;

    protected $table = 'vessel_positions';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'speed_knots' => 'float',
            'course_degrees' => 'float',
            'eta' => 'immutable_datetime',
            'reported_at' => 'immutable_datetime',
            'fetched_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    /**
     * How old the provider's own sighting is now, in minutes.
     */
    public function ageMinutes(?CarbonImmutable $now = null): int
    {
        return (int) max(0, ($now ?? CarbonImmutable::now('UTC'))->diffInMinutes($this->reported_at, false) * -1);
    }

    public function isStale(?CarbonImmutable $now = null): bool
    {
        return $this->ageMinutes($now) > (int) config('cargoflow.integrations.position_stale_minutes', 360);
    }

    public function coordinates(): string
    {
        return number_format($this->latitude, 4).', '.number_format($this->longitude, 4);
    }

    /**
     * @return BelongsTo<Vessel, $this>
     */
    public function vessel(): BelongsTo
    {
        return $this->belongsTo(Vessel::class);
    }
}
