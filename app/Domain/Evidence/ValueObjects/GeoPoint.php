<?php

declare(strict_types=1);

namespace App\Domain\Evidence\ValueObjects;

/**
 * A WGS84 position as decimal-degree strings (as stored: DECIMAL(9,6)).
 */
final readonly class GeoPoint
{
    public function __construct(
        public string $latitude,
        public string $longitude,
    ) {}

    public static function tryFrom(?string $latitude, ?string $longitude): ?self
    {
        return $latitude !== null && $longitude !== null ? new self($latitude, $longitude) : null;
    }
}
