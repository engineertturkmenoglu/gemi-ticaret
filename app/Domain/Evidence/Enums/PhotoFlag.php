<?php

declare(strict_types=1);

namespace App\Domain\Evidence\Enums;

/**
 * Findings of a ticket photo check. "Inconsistencies" need a person to look at the evidence;
 * "limitations" only mean something could not be checked.
 */
enum PhotoFlag: string
{
    // Inconsistencies
    case FarFromSite = 'far_from_site';
    case DestinationAtPort = 'destination_at_port';
    case TimeMismatch = 'time_mismatch';
    case CapturedInFuture = 'captured_in_future';
    case EditingSoftware = 'editing_software';
    case ModifiedAfterCapture = 'modified_after_capture';
    case PhotoReused = 'photo_reused';

    // Limitations
    case NoMetadata = 'no_metadata';
    case NoCaptureTime = 'no_capture_time';
    case NoLocation = 'no_location';
    case NoReferenceLocation = 'no_reference_location';
    case TimezoneAssumed = 'timezone_assumed';

    public function isInconsistency(): bool
    {
        return in_array($this, [
            self::FarFromSite, self::DestinationAtPort, self::TimeMismatch, self::CapturedInFuture,
            self::EditingSoftware, self::ModifiedAfterCapture, self::PhotoReused,
        ], true);
    }

    public function label(): string
    {
        return __('evidence.flags.'.$this->value);
    }
}
