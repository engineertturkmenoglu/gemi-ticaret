<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Evidence\Enums\PhotoFlag;
use App\Domain\Evidence\Enums\PhotoVerificationStatus;
use App\Support\Audit\Auditable;
use App\Support\Database\HasPublicUlid;
use App\Support\Tenancy\BelongsToCompany;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A ticket photo attached to a measurement, with what its EXIF data says and how that compares
 * with the recorded weighing. Written once; a new photo is a new row.
 *
 * @property int $id
 * @property string $ulid
 * @property int $company_id
 * @property int $measurement_event_id
 * @property int $document_id
 * @property string $sha256
 * @property PhotoVerificationStatus $status
 * @property list<string> $flags
 * @property CarbonImmutable|null $captured_at
 * @property bool $capture_offset_known
 * @property string|null $latitude
 * @property string|null $longitude
 * @property string|null $reference_latitude
 * @property string|null $reference_longitude
 * @property string|null $reference_source
 * @property int|null $distance_m
 * @property int|null $port_distance_m
 * @property int|null $time_delta_seconds
 * @property string|null $camera_make
 * @property string|null $camera_model
 * @property string|null $software
 * @property int|null $uploaded_by_user_id
 * @property CarbonImmutable|null $created_at
 * @property-read MeasurementEvent $measurement
 * @property-read Document $document
 */
class PhotoEvidence extends Model
{
    use Auditable, BelongsToCompany, HasPublicUlid;

    protected $table = 'photo_evidence';

    protected $guarded = ['*'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => PhotoVerificationStatus::class,
            'flags' => 'array',
            'captured_at' => 'immutable_datetime',
            'capture_offset_known' => 'boolean',
            'latitude' => 'decimal:6',
            'longitude' => 'decimal:6',
            'reference_latitude' => 'decimal:6',
            'reference_longitude' => 'decimal:6',
            'distance_m' => 'integer',
            'port_distance_m' => 'integer',
            'time_delta_seconds' => 'integer',
        ];
    }

    /**
     * @return list<PhotoFlag>
     */
    public function flagEnums(): array
    {
        return array_values(array_filter(array_map(fn (string $f) => PhotoFlag::tryFrom($f), $this->flags)));
    }

    /**
     * @return BelongsTo<MeasurementEvent, $this>
     */
    public function measurement(): BelongsTo
    {
        return $this->belongsTo(MeasurementEvent::class, 'measurement_event_id');
    }

    /**
     * @return BelongsTo<Document, $this>
     */
    public function document(): BelongsTo
    {
        return $this->belongsTo(Document::class);
    }
}
