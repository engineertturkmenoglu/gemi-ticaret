<?php

declare(strict_types=1);

namespace App\Domain\Logistics\Actions;

use App\Models\Driver;

/**
 * Right to erasure for drivers. Trips and measurements keep pointing at the (now anonymous) driver,
 * so the operational evidence stays intact.
 */
final class AnonymizeDriver
{
    public function __invoke(Driver $driver): void
    {
        if ($driver->isAnonymized()) {
            return;
        }

        $driver->forceFill([
            'full_name' => Driver::ANONYMIZED_NAME,
            'phone' => null,
            'license_number' => null,
            'national_id_hash' => null,
            'national_id_last4' => null,
            'anonymized_at' => now(),
        ])->save();
    }
}
