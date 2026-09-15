<?php

declare(strict_types=1);

namespace App\Domain\Logistics\Enums;

use App\Domain\Reconciliation\Enums\TransportMode;

enum AssetKind: string
{
    case Truck = 'truck';
    case Trailer = 'trailer';
    case RailWagon = 'rail_wagon';
    case Barge = 'barge';
    case Container = 'container';

    public function mode(): TransportMode
    {
        return match ($this) {
            self::Truck, self::Trailer => TransportMode::Truck,
            self::RailWagon => TransportMode::Rail,
            self::Barge => TransportMode::Barge,
            self::Container => TransportMode::ContainerHaul,
        };
    }

    public function label(): string
    {
        return __('logistics.asset_kinds.'.$this->value);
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
