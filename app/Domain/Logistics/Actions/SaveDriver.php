<?php

declare(strict_types=1);

namespace App\Domain\Logistics\Actions;

use App\Domain\Counterparty\Enums\CounterpartyType;
use App\Domain\Logistics\Exceptions\InvalidFleetRecord;
use App\Domain\Logistics\Services\NationalIdHasher;
use App\Models\Counterparty;
use App\Models\Driver;

final readonly class SaveDriver
{
    public function __construct(private NationalIdHasher $hasher) {}

    /**
     * @param  string|null  $nationalId  kept only as keyed hash + last four digits; null keeps the stored values
     */
    public function __invoke(string $fullName, ?Counterparty $carrier, ?string $phone, ?string $licenseNumber, ?string $nationalId, ?Driver $driver = null): Driver
    {
        if ($driver !== null && $driver->isAnonymized()) {
            throw new InvalidFleetRecord('full_name', 'logistics.errors.driver_anonymized');
        }

        if ($carrier !== null && ! in_array(CounterpartyType::Carrier, $carrier->loadMissing('typeAssignments')->types(), true)) {
            throw new InvalidFleetRecord('carrier', 'logistics.errors.not_a_carrier');
        }

        $attributes = [
            'full_name' => $fullName,
            'carrier_id' => $carrier?->id,
            'phone' => $phone,
            'license_number' => $licenseNumber,
        ];

        if ($nationalId !== null) {
            $digits = (string) preg_replace('/\D/', '', $nationalId);
            if (strlen($digits) < 5 || strlen($digits) > 20) {
                throw new InvalidFleetRecord('national_id', 'logistics.errors.national_id');
            }

            $hash = $this->hasher->hash($digits);
            $duplicate = Driver::query()->where('national_id_hash', $hash)
                ->when($driver, fn ($q, Driver $d) => $q->whereKeyNot($d->id))->exists();
            if ($duplicate) {
                throw new InvalidFleetRecord('national_id', 'logistics.errors.driver_exists');
            }

            $attributes['national_id_hash'] = $hash;
            $attributes['national_id_last4'] = $this->hasher->lastFour($digits);
        }

        $driver ??= new Driver;
        $driver->forceFill($attributes)->save();

        return $driver;
    }
}
