<?php

declare(strict_types=1);

namespace App\Domain\Evidence\Services;

use App\Domain\Evidence\Enums\PhotoFlag;
use App\Domain\Evidence\Enums\PhotoVerificationStatus;
use App\Domain\Evidence\ValueObjects\GeoPoint;
use App\Domain\Evidence\ValueObjects\PhotoMetadata;
use App\Domain\Evidence\ValueObjects\PhotoVerification;
use Carbon\CarbonImmutable;

/**
 * Deterministic comparison of what a ticket photo says (EXIF) with what was recorded. Produces
 * indicators for a person; it never changes or rejects the measurement itself.
 */
final readonly class PhotoVerifier
{
    public function __construct(private GeoDistance $distance) {}

    /**
     * @param  GeoPoint|null  $reference  where the weighing is expected to have happened
     * @param  GeoPoint|null  $port  discharge port, used to spot destination tickets photographed at the port
     */
    public function verify(
        PhotoMetadata $photo,
        CarbonImmutable $measuredAt,
        CarbonImmutable $uploadedAt,
        ?GeoPoint $reference,
        ?GeoPoint $port,
        bool $isDestination,
        bool $reused,
    ): PhotoVerification {
        $flags = [];
        $distance = null;
        $portDistance = null;
        $delta = null;
        $placeChecked = false;
        $timeChecked = false;

        if ($reused) {
            $flags[] = PhotoFlag::PhotoReused;
        }

        if (! $photo->hasMetadata) {
            $flags[] = PhotoFlag::NoMetadata;

            return $this->result($flags, false, false, null, null, null);
        }

        if ($photo->hasLocation()) {
            $taken = new GeoPoint((string) $photo->latitude, (string) $photo->longitude);
            if ($reference !== null) {
                $distance = $this->distance->meters($taken->latitude, $taken->longitude, $reference->latitude, $reference->longitude);
                $placeChecked = true;
                if ($distance > $this->maxDistance()) {
                    $flags[] = PhotoFlag::FarFromSite;
                }
            } else {
                $flags[] = PhotoFlag::NoReferenceLocation;
            }
            if ($isDestination && $port !== null) {
                $portDistance = $this->distance->meters($taken->latitude, $taken->longitude, $port->latitude, $port->longitude);
                if ($portDistance <= $this->maxDistance()) {
                    $flags[] = PhotoFlag::DestinationAtPort;
                }
            }
        } else {
            $flags[] = PhotoFlag::NoLocation;
        }

        if ($photo->capturedAt !== null) {
            $delta = (int) $measuredAt->diffInSeconds($photo->capturedAt, false);
            $timeChecked = true;
            if (abs($delta) > $this->maxDeltaMinutes() * 60) {
                $flags[] = PhotoFlag::TimeMismatch;
            }
            if ($photo->capturedAt->greaterThan($uploadedAt->addMinutes(5))) {
                $flags[] = PhotoFlag::CapturedInFuture;
            }
            if (! $photo->offsetKnown) {
                $flags[] = PhotoFlag::TimezoneAssumed;
            }
            if ($photo->modifiedAt !== null && $photo->capturedAt->diffInSeconds($photo->modifiedAt, false) > $this->maxModifiedDelay()) {
                $flags[] = PhotoFlag::ModifiedAfterCapture;
            }
        } else {
            $flags[] = PhotoFlag::NoCaptureTime;
        }

        if ($photo->software !== null && $this->isEditor($photo->software)) {
            $flags[] = PhotoFlag::EditingSoftware;
        }

        return $this->result($flags, $placeChecked, $timeChecked, $distance, $portDistance, $delta);
    }

    /**
     * @param  list<PhotoFlag>  $flags
     */
    private function result(array $flags, bool $placeChecked, bool $timeChecked, ?int $distance, ?int $portDistance, ?int $delta): PhotoVerification
    {
        $inconsistent = array_filter($flags, fn (PhotoFlag $f) => $f->isInconsistency()) !== [];

        $status = match (true) {
            $inconsistent => PhotoVerificationStatus::Review,
            $placeChecked && $timeChecked => PhotoVerificationStatus::Consistent,
            default => PhotoVerificationStatus::Partial,
        };

        return new PhotoVerification($status, $flags, $distance, $portDistance, $delta);
    }

    private function isEditor(string $software): bool
    {
        $needle = mb_strtolower($software);
        foreach ((array) config('cargoflow.evidence.editing_software', []) as $editor) {
            if (is_string($editor) && $editor !== '' && str_contains($needle, $editor)) {
                return true;
            }
        }

        return false;
    }

    private function maxDistance(): int
    {
        return (int) config('cargoflow.evidence.photo_max_distance_m', 1500);
    }

    private function maxDeltaMinutes(): int
    {
        return (int) config('cargoflow.evidence.photo_max_time_delta_minutes', 45);
    }

    private function maxModifiedDelay(): int
    {
        return (int) config('cargoflow.evidence.photo_max_modified_delay_seconds', 120);
    }
}
