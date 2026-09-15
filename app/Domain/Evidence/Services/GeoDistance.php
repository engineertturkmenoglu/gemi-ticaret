<?php

declare(strict_types=1);

namespace App\Domain\Evidence\Services;

/**
 * Great-circle distance (haversine, mean Earth radius). Floating point is acceptable here: the result
 * is an evidence indicator rounded to whole metres, never a quantity or money figure (ADR-034).
 */
final class GeoDistance
{
    private const float EARTH_RADIUS_M = 6_371_008.8;

    public function meters(string $lat1, string $lng1, string $lat2, string $lng2): int
    {
        $lat1Rad = deg2rad((float) $lat1);
        $lat2Rad = deg2rad((float) $lat2);
        $deltaLat = $lat2Rad - $lat1Rad;
        $deltaLng = deg2rad((float) $lng2 - (float) $lng1);

        $a = sin($deltaLat / 2) ** 2 + cos($lat1Rad) * cos($lat2Rad) * sin($deltaLng / 2) ** 2;

        return (int) round(2 * self::EARTH_RADIUS_M * atan2(sqrt($a), sqrt(1 - $a)));
    }
}
