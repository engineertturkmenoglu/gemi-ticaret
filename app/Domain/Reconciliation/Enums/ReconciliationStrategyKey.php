<?php

declare(strict_types=1);

namespace App\Domain\Reconciliation\Enums;

use App\Domain\Cargo\Enums\CargoType;
use App\Domain\Cargo\Enums\PrimaryMeasure;

/**
 * Which reconciliation mathematics applies to a cargo (SPEC §3.3). Selection is a pure function of
 * cargo type and primary measure; dashboards and P&L consume only ReconciliationResult.
 */
enum ReconciliationStrategyKey: string
{
    case BulkWeight = 'bulk_weight';
    case LiquidVolume = 'liquid_volume';
    case UnitCount = 'unit_count';
    case Container = 'container';
    case Piece = 'piece';

    public static function for(CargoType $type, PrimaryMeasure $measure): self
    {
        return match (true) {
            $type === CargoType::BulkLiquid && $measure === PrimaryMeasure::Volume => self::LiquidVolume,
            $measure === PrimaryMeasure::Weight => self::BulkWeight,
            $measure === PrimaryMeasure::Container => self::Container,
            in_array($type, [CargoType::Project, CargoType::RoRo], true) => self::Piece,
            default => self::UnitCount,
        };
    }
}
