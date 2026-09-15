<?php

declare(strict_types=1);

namespace App\Domain\Evidence\ValueObjects;

use Carbon\CarbonImmutable;

/**
 * What a photo says about itself. Times are UTC; `offsetKnown` is false when the camera did not
 * record its UTC offset and the fallback zone was assumed.
 */
final readonly class PhotoMetadata
{
    public function __construct(
        public bool $hasMetadata,
        public ?CarbonImmutable $capturedAt = null,
        public bool $offsetKnown = false,
        public ?CarbonImmutable $modifiedAt = null,
        public ?string $latitude = null,
        public ?string $longitude = null,
        public ?string $make = null,
        public ?string $model = null,
        public ?string $software = null,
    ) {}

    public static function none(): self
    {
        return new self(false);
    }

    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }
}
