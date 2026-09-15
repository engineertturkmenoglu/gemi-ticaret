<?php

declare(strict_types=1);

namespace App\Domain\Vessel\Enums;

enum VesselType: string
{
    case BulkCarrier = 'bulk_carrier';
    case GeneralCargo = 'general_cargo';
    case Multipurpose = 'multipurpose';
    case Tanker = 'tanker';
    case Container = 'container';
    case RoRo = 'roro';
    case Barge = 'barge';
    case Other = 'other';

    public function label(): string
    {
        return __('vessels.types.'.$this->value);
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];
        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }
}
