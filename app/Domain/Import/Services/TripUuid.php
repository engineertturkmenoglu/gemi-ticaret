<?php

declare(strict_types=1);

namespace App\Domain\Import\Services;

use Ramsey\Uuid\Uuid;

/**
 * Deterministic client UUIDs for imported trips: the same row (fingerprint) always maps to the same
 * leg and destination measurement, so re-imports and job retries cannot create duplicates.
 */
final class TripUuid
{
    private const string NAMESPACE = '6f1c2d8e-3b4a-5c6d-9e7f-0a1b2c3d4e5f';

    public static function forLoad(string $fingerprint): string
    {
        return Uuid::uuid5(self::NAMESPACE, 'load:'.$fingerprint)->toString();
    }

    public static function forArrival(string $fingerprint): string
    {
        return Uuid::uuid5(self::NAMESPACE, 'arrival:'.$fingerprint)->toString();
    }
}
